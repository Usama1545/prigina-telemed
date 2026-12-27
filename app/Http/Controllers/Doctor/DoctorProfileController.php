<?php

namespace App\Http\Controllers\Doctor;

use App\Exceptions\SlotUnavailableException;
use App\Http\Controllers\Concerns\OpensAppointmentCalls;
use App\Http\Controllers\Controller;
use App\Mail\AppointmentCompleted;
use App\Mail\AppointmentConfirmed;
use App\Mail\AppointmentRejected;
use App\Services\CountriesOfPracticeService;
use App\Services\DoctorAvailabilityService;
use App\Services\DoctorDirectory;
use App\Services\FirebaseAuthService;
use App\Services\FirestoreService;
use App\Support\AppointmentState;
use App\Support\AppointmentTime;
use App\Support\CallWindow;
use App\Support\CountriesOfPractice;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Kreait\Firebase\Contract\Auth;
use Kreait\Firebase\Contract\Storage;
use Stripe\Account;
use Stripe\AccountLink;
use Stripe\Stripe;
use Symfony\Component\Intl\Countries;

class DoctorProfileController extends Controller
{
    use OpensAppointmentCalls;

    protected $firestore;

    protected $availabilityService;

    public function __construct(FirestoreService $firestore, DoctorAvailabilityService $availabilityService)
    {
        $this->firestore = $firestore;
        $this->availabilityService = $availabilityService;
    }

    public function dashboard(Request $request)
    {
        $uid = current_user()['uid'];

        $appointments = app(FirestoreService::class)
            ->query('appointments', [
                ['field' => 'doctorId', 'op' => '=', 'value' => $uid],
            ])['documents'] ?? [];

        $doctorTimezone = AppointmentTime::timezone(current_user()['timezone'] ?? null);

        // parsed_date is the appointment's start in the doctor's own timezone.
        $appointments = collect($appointments)->map(function ($appointment) use ($doctorTimezone) {
            $appointment['parsed_date'] = AppointmentTime::startUtc($appointment)?->setTimezone($doctorTimezone);

            return $appointment;
        });

        $pastAppointments = $appointments->filter(function ($appointment) {
            return ($appointment['status'] ?? null) === 'completed';
        });

        $futureAppointments = $appointments->filter(function ($appointment) {
            return ($appointment['status'] ?? null) === 'confirmed';
        });

        $waitingAppointments = $appointments->filter(function ($appointment) {

            return in_array(
                $appointment['status'] ?? null,
                ['pending', 'confirmed']
            );
        });

        $todayAppointments = $futureAppointments->filter(function ($appointment) use ($doctorTimezone) {

            return $appointment['parsed_date']
                ? $appointment['parsed_date']->isSameDay(Carbon::now($doctorTimezone))
                : false;
        });

        $revenueRecords = app(FirestoreService::class)
            ->query('doctor_revenue', [
                ['field' => 'doctorId', 'op' => '=', 'value' => $uid],
                ['field' => 'status', 'op' => '=', 'value' => 'paid'],
            ], null, null, 'createdAt', 'DESC')['documents'] ?? [];

        $totalEarnings = collect($revenueRecords)->sum(function ($record) {
            return ($record['netAmount'] ?? 0) / 100;
        });

        $notifications = app(FirestoreService::class)
            ->query('notifications', [
                ['field' => 'userId', 'op' => '=', 'value' => $uid],
            ], null, null, 'createdAt', 'DESC')['documents'] ?? [];

        return view('doctor.dashboard', [
            'appointments' => $appointments,
            'pastAppointments' => $pastAppointments,
            'futureAppointments' => $futureAppointments,
            'waitingAppointments' => $waitingAppointments->count(),
            'todayAppointments' => $todayAppointments,
            'totalEarnings' => $totalEarnings,
            'notifications' => $notifications,
        ]);
    }

    public function update(Request $request, CountriesOfPracticeService $countriesOfPractice)
    {

        // ✅ Validation
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'qualification' => 'required|array|min:1',
            'experience' => 'required|string',
            'specializations' => 'required|array|min:1',
            'languages' => 'required|array|min:1',
            // Countries of Practice; documents only needed for new or replaced licences.
            ...$countriesOfPractice->rules(documentRequired: false),
            'consultationFee' => 'required|numeric|min:'.\App\Http\Controllers\BookingController::MIN_CONSULTATION_FEE,
            'workingDays' => 'required|array',
            'workingHours' => 'required|array',
            'breaks' => 'nullable|string',
            'slotDuration' => 'required|numeric',
            'timezone' => 'required|string',
            'bio' => 'nullable|array',
            'bio.en' => 'nullable|string',
            'bio.es' => 'nullable|string',
            'bio.fr' => 'nullable|string',
            'bio.ar' => 'nullable|string',
        ], $countriesOfPractice->messages());

        $uid = current_user()['uid'];
        $countriesOfPractice->assertLicensesAvailable($request->input('practice', []), $uid);

        $data = collect($validated)->only([
            'name',
            'phone',
            'email',
            'gender',
            'dob',
            'qualification',
            'experience',
            'specializations',
            'consultationFee',
            'workingDays',
            'workingHours',
            'slotDuration',
            'timezone',
        ])->toArray();

        $bioInput = $validated['bio'] ?? [];

        $data['bio'] = [
            'en' => $bioInput['en'] ?? '',
            'es' => $bioInput['es'] ?? '',
            'fr' => $bioInput['fr'] ?? '',
            'ar' => $bioInput['ar'] ?? '',
        ];

        $breaks = [];

        if (! empty($validated['breaks'])) {
            $breaks = explode(',', $validated['breaks']);
        }

        // Countries of Practice: new or changed licences go back for admin
        // review (hidden from patients in that country until approved);
        // existing appointments are not affected.
        $doctor = $this->firestore->find('doctors', $uid) ?? [];
        $entries = $countriesOfPractice->saveFromProfile(
            $doctor,
            $request->input('practice', []),
            $request->file('practice', []),
            $uid,
        );
        $data = [...$data, ...CountriesOfPractice::fields($entries)];

        // A new or changed country unverifies the account (hidden from every
        // patient list) until an admin re-approves it. pendingReverification
        // lets the doctor keep logging in meanwhile.
        $previous = CountriesOfPractice::of($doctor) ?: array_filter([CountriesOfPractice::fromLegacy($doctor)]);
        $needsReview = CountriesOfPractice::hasNewSubmissions($previous, $entries);
        $wasVerified = ($doctor['isVerified'] ?? false) === true;
        if ($needsReview && ($wasVerified || ($doctor['pendingReverification'] ?? false))) {
            $data['isVerified'] = false;
            $data['pendingReverification'] = true;
        }

        $this->firestore->update('doctors', $uid, [
            ...$data,
            'languages' => $validated['languages'],
            'breaks' => $breaks,
            'consultationFee' => intval($validated['consultationFee']),
            'timezone' => $validated['timezone'],
        ]);

        // Countries of Practice may have changed which countries list this doctor.
        DoctorDirectory::forget();

        if (($data['pendingReverification'] ?? false) === true) {
            Cache::forget('admin:stats');
            $this->notifyAdminsOfCountryChange($uid, $validated['name']);
        }

        return redirect()->back()->with('success', __('app.flash.profile_updated'));
    }

    /** Tells every admin that a doctor's Countries of Practice need review. */
    protected function notifyAdminsOfCountryChange(string $doctorId, string $doctorName): void
    {
        try {
            $admins = $this->firestore->query('admins', [], 50)['documents'] ?? [];
            foreach ($admins as $admin) {
                $adminId = $admin['uid'] ?? $admin['id'] ?? $admin['documentId'] ?? null;
                if (! $adminId) {
                    continue;
                }
                $this->firestore->create('notifications', [
                    'userId' => $adminId,
                    'title' => 'Countries of Practice updated',
                    'description' => 'Dr. '.$doctorName.' added or changed a Country of Practice. Their account needs re-verification.',
                    'type' => 'doctor_reverification',
                    'data' => ['action' => 'verify_doctor', 'doctorId' => $doctorId],
                    'isRead' => false,
                    'createdAt' => now(),
                ]);
            }
        } catch (\Throwable $e) {
            // The profile is saved either way; the admin review queue still lists the doctor.
            Log::error('Admin notification for Countries of Practice change failed: '.$e->getMessage());
        }
    }

    public function updatePhoto(Request $request)
    {
        $request->validate([
            'image' => 'required|image|mimes:jpg,jpeg,png,webp|max:2048',
        ]);

        $uid = current_user()['uid'];
        $image = $request->file('image');
        $fileName = time().'_'.$image->getClientOriginalName();

        $filePath = "profile_pictures/doctor_profiles/{$uid}/{$fileName}";

        /** @var Storage $storage */
        $storage = app('firebase.storage');
        $bucket = $storage->getBucket();

        $bucket->upload(
            fopen($image->getRealPath(), 'r'),
            [
                'name' => $filePath,
                'predefinedAcl' => 'publicRead',
            ]
        );

        $imageUrl = 'https://storage.googleapis.com/'.$bucket->name().'/'.$filePath;

        $this->firestore->update('doctors', $uid, ['profilePicture' => $imageUrl]);

        DoctorDirectory::forget();

        return response()->json([
            'url' => $imageUrl,
            'message' => __('app.flash.profile_photo_updated'),
        ]);
    }

    public function appointments(Request $request)
    {
        $uid = current_user()['uid'];

        $cursor = $request->query('cursor');

        if ($cursor) {
            $cursor = json_decode($cursor, true);
        }

        $result = $this->firestore->query(
            'appointments',
            [
                [
                    'field' => 'doctorId',
                    'op' => '=',
                    'value' => $uid,
                ],
            ],
            20,
            $cursor,
            'createdAt',
            'DESC'
        );

        $appointments = $result['documents'] ?? [];

        $grouped = [
            'upcoming' => [],
            'pending' => [],
            'cancelled' => [],
            'completed' => [],
            'missed' => [],
        ];
        $now = Carbon::now('UTC');

        foreach ($appointments as $appointment) {

            $status = AppointmentState::status($appointment);

            // Confirmed but no consultation call before the call window closed;
            // an admin reviews it (CallWindow::isMissed).
            if (CallWindow::isMissed($appointment, $now)) {
                $grouped['missed'][] = $appointment;
            } elseif ($status === 'confirmed') {
                $grouped['upcoming'][] = $appointment;
            } elseif ($status === AppointmentState::PENDING_PAYMENT) {
                $grouped['pending'][] = $appointment;
            } elseif ($status === 'cancelled') {
                $grouped['cancelled'][] = $appointment;
            } elseif ($status === 'completed') {
                $grouped['completed'][] = $appointment;
            }
        }

        return view('doctor.appointments', [
            'appointments' => $grouped,
            'nextCursor' => $result['nextCursor'] ?? null,
            'hasMore' => $result['hasMore'] ?? false,
        ]);
    }

    public function profile(Request $request)
    {
        $uid = current_user()['uid'];
        $doctor = $this->firestore->find('doctors', $uid);
        $specializations = $this->firestore->get('categories');
        $workingDays = current_user()['workingDays'] ?? [];
        $workingHours = current_user()['workingHours'] ?? [];
        $breaks = current_user()['breaks'] ?? [];
        $countries = Countries::getNames();

        return view('doctor.profile-settings', compact('doctor', 'specializations', 'workingDays', 'workingHours', 'breaks', 'countries'));
    }

    public function changePassword(Request $request, Auth $auth)
    {

        $email = current_user()['email'];
        $uid = current_user()['uid'];

        $request->validate([
            'current_password' => 'required|string',
            'password' => 'required|string|min:6|confirmed',
        ]);

        $response = Http::post(
            'https://identitytoolkit.googleapis.com/v1/accounts:signInWithPassword?key='.config('services.firebase.api_key'),
            [
                'email' => $email,
                'password' => $request->current_password,
                'returnSecureToken' => true,
            ]
        );

        if ($response->failed()) {
            return back()->withErrors([
                'current_password' => 'Current password is incorrect',
            ]);
        }

        $updatedUser = $auth->updateUser($uid, [
            'password' => $request->password,
        ]);

        // Debug (temporary)
        if (! $updatedUser) {
            dd(__('app.flash.password_update_failed'));

            return back()->withErrors(['password' => __('app.flash.password_update_failed')]);
        }

        return redirect()->back()->with('success', __('app.flash.password_updated'));

    }

    public function deleteAccount(Request $request, FirebaseAuthService $authService)
    {
        $uid = current_user()['uid'];

        $authService->disableUser($uid);
        $authService->revokeRefreshTokens($uid);

        // Only the auth account is disabled here — the Firestore doctor
        // document is intentionally left in place, just flagged inactive.
        $this->firestore->update('doctors', $uid, [
            'isActive' => false,
            'accountDeleted' => true,
            'deletedAt' => now()->toDateTimeString(),
        ]);

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', __('app.flash.account_deleted'));
    }

    public function conversations()
    {
        $uid = current_user()['uid'];

        $filteredConversations = $this->firestore->query('conversations', [
            ['field' => 'doctorId', 'op' => '=', 'value' => $uid],
        ], null, null, 'lastMessageTime', 'DESC');

        // Only show conversations where a paid/confirmed appointment exists with that patient
        $patientsWithAppointments = chat_eligible_user_ids($uid, 'doctor');

        $conversations = collect($filteredConversations['documents'] ?? [])
            ->filter(fn ($conv) => isset($patientsWithAppointments[$conv['patientId'] ?? '']))
            ->filter(fn ($conv) => ! ($conv['deletedByDoctor'] ?? false))
            ->map(fn ($conversation) => $this->normalizeConversation($conversation))
            ->values()
            ->all();

        return view('doctor.chat', compact('conversations'));
    }

    public function messages(Request $request, $id)
    {
        $limit = min(max((int) $request->query('limit', 30), 1), 50);
        $page = max((int) $request->query('page', 1), 1);
        $offset = ($page - 1) * $limit;

        $messages = $this->firestore->queryOffset('messages', [
            ['field' => 'conversationId', 'op' => '=', 'value' => $id],
        ], $limit + 1, $offset, 'timestamp', 'DESC');

        $hasMore = count($messages) > $limit;
        $messages = array_slice($messages, 0, $limit);
        $messages = array_reverse($messages);

        return response()->json([
            'messages' => $messages,
            'nextPage' => $hasMore ? $page + 1 : null,
            'hasMore' => $hasMore,
        ]);
    }

    public function sendMessage(Request $request, $id)
    {
        $validated = $request->validate([
            'text' => 'nullable|string',
            'type' => 'nullable|string',
            'file' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf,doc,docx,txt|max:5048',
        ]);
        $conversation = $this->firestore->find('conversations', $id);

        $uid = current_user()['uid'];

        if (! $conversation || ($conversation['doctorId'] ?? null) !== $uid) {
            abort(404);
        }

        if (! can_chat($conversation['patientId'] ?? '', $uid)) {
            abort(403, 'You must have an appointment with this patient before starting a chat.');
        }

        $data = [
            'conversationId' => $id,
            'senderId' => $uid,
            'receiverId' => $conversation['patientId'],
            'timestamp' => now(),
            'type' => 'text',
            'text' => $request->text ?? '',
            'imageUrl' => null,
            'documentUrl' => null,
            'isRead' => false,
        ];

        // HANDLE FILE
        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $fileName = time().'_'.$file->getClientOriginalName();

            $filePath = "/chat_images/{$id}/{$fileName}";

            $storage = app('firebase.storage');
            $bucket = $storage->getBucket();

            $bucket->upload(
                fopen($file->getRealPath(), 'r'),
                [
                    'name' => $filePath,
                    'predefinedAcl' => 'publicRead',
                ]
            );

            $imageUrl = 'https://storage.googleapis.com/'.$bucket->name().'/'.$filePath;

            if (str_contains($file->getMimeType(), 'image')) {
                $data['imageUrl'] = $imageUrl;
                $data['type'] = 'image';
                $data['text'] = '📷 Photo';
            } else {
                $data['documentUrl'] = $imageUrl;
                $data['type'] = 'document';
                $data['text'] = '📄 Document';
            }
        }
        $this->firestore->update('conversations', $id, [
            'lastMessage' => $data['text'],
            'lastMessageSender' => current_user()['uid'] ?? '',
            'lastMessageTime' => now(),
            'patientUnreadCount' => ((int) ($conversation['patientUnreadCount'] ?? 0)) + 1,
            'updatedAt' => now(),
        ]);

        // SAVE TO FIRESTORE
        $this->firestore->create('messages', $data);

        return response()->json([
            'success' => true,
            'message' => $data,
        ]);
    }

    public function cancelAppointment($id)
    {
        $appointment = $this->firestore->find('appointments', $id);

        // Block cancellation within 24 hours of the appointment (only applies once
        // the booking is confirmed — a still-pending request can be declined anytime)
        $apptStart = $appointment ? AppointmentTime::startUtc($appointment) : null;
        if (($appointment['status'] ?? '') === 'confirmed' && $apptStart && $apptStart->lte(now()->addHours(24))) {
            return redirect()->back()->with('error', __('app.flash.cannot_cancel_24h'));
        }

        $this->firestore->update('appointments', $id, [
            'status' => 'cancelled',
            'cancelledBy' => 'doctor',
            'cancelledAt' => now(),
            'updatedAt' => now(),
        ]);

        if ($appointment) {
            $patient = $this->firestore->find('patients', $appointment['patientId'] ?? '');
            $email = $patient['email'] ?? null;
            if ($email) {
                try {
                    Mail::to($email)->send(new AppointmentRejected($appointment));
                } catch (\Throwable $e) {
                    Log::error('appointment-rejected-email-failed', [
                        'appointment' => $id,
                        'email' => $email,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return redirect()->back()->with('success', __('app.flash.appointment_cancelled'));
    }

    public function deleteAppointment($id)
    {
        $appointment = $this->firestore->find('appointments', $id);

        if (! $appointment || ($appointment['doctorId'] ?? '') !== current_user()['uid']) {
            return redirect()->back()->with('error', __('app.flash.appointment_not_found'));
        }

        $this->firestore->delete('appointments', $id);

        return redirect()->back()->with('success', __('app.flash.appointment_deleted'));
    }

    public function appointmentDetails($id)
    {
        $appointment = $this->firestore->find('appointments', $id);

        // Doctors may only see their own appointments.
        if (! $appointment || ($appointment['doctorId'] ?? null) !== (current_user()['uid'] ?? null)) {
            return response()->json(['success' => false, 'message' => __('app.flash.appointment_not_found')], 404);
        }

        if ($appointment) {
            $when = appointment_when($appointment);
            $appointment['displayDate'] = $when['date'];
            $appointment['displayTime'] = $when['label'];
        }

        return response()->json($appointment);
    }

    public function zegoToken()
    {
        $user = current_user();

        if (! $user) {
            return response()->json(['error' => 'Unauthenticated'], 401);
        }

        return response()->json([
            'token' => generateZegoToken($user['uid']),
            'userID' => $user['uid'],
            'userName' => $user['name'] ?: 'Doctor',
            'appID' => (int) config('services.zego.app_id'),
        ]);
    }

    public function audioCall($id)
    {
        return $this->openCallPage($id, null, 'audio', route('doctor.conversations.show', $id));
    }

    public function videoCall($id)
    {
        return $this->openCallPage($id, null, 'video', route('doctor.conversations.show', $id));
    }

    public function appointmentVideoCall($appointmentId)
    {
        return $this->openCallPage(null, $appointmentId, 'video', route('doctor.appointments'));
    }

    public function appointmentAudioCall($appointmentId)
    {
        return $this->openCallPage(null, $appointmentId, 'audio', route('doctor.appointments'));
    }

    public function createConversation($id)
    {
        $patient = $this->firestore->find('patients', $id);
        $doctor = current_user();

        if (! $doctor) {
            abort(403);
        }

        if (! $patient) {
            abort(404);
        }

        if (! can_chat($patient['uid'], $doctor['uid'])) {
            abort(403, 'You must have an appointment with this patient before starting a chat.');
        }

        $conversation = $this->firestore->query(
            'conversations',
            [
                [
                    'field' => 'patientId',
                    'op' => '=',
                    'value' => $patient['uid'],
                ],
                [
                    'field' => 'doctorId',
                    'op' => '=',
                    'value' => $doctor['uid'],
                ],
            ],
            null,
            null,
            'createdAt',
            'DESC'
        );

        if (! empty($conversation['documents'])) {

            return redirect()
                ->route('doctor.conversations');
        }
        $docID = Str::random(60);
        $this->firestore->createWithId('conversations', $docID, [
            'doctorId' => $doctor['uid'],
            'doctorName' => $doctor['name'] ?? '',
            'doctorSpecialty' => $doctor['specializations'][0] ?? '',
            'patientId' => $patient['uid'],
            'patientName' => $patient['name'] ?? '',
            'patientAge' => $patient['dob'] ?? '',
            'patientGender' => $patient['gender'] ?? '',
            'doctorUnreadCount' => 0,
            'patientUnreadCount' => 0,
            'unreadCount' => 0,
            'lastMessage' => '',
            'lastMessageSender' => '',
            'lastMessageTime' => null,
            'lastReadByDoctor' => null,
            'lastReadByPatient' => null,
            'deletedByPatient' => false,
            'deletedByDoctor' => false,
            'createdAt' => now(),
            'updatedAt' => now(),
        ]);

        return redirect()
            ->route('doctor.conversations');
    }

    public function availableTimings()
    {
        $workingDays = current_user()['workingDays'] ?? [];
        $workingHours = current_user()['workingHours'] ?? [];
        $breaks = current_user()['breaks'] ?? [];

        return view('doctor.available-timings', [
            'workingDays' => $workingDays,
            'workingHours' => $workingHours,
            'breaks' => $breaks,
        ]);
    }

    public function updateAvailableTimings(Request $request)
    {
        $uid = current_user()['uid'];

        $validated = $request->validate([
            'consultationFee' => 'required|numeric|min:'.\App\Http\Controllers\BookingController::MIN_CONSULTATION_FEE,
            'workingDays' => 'required|array',
            'workingHours' => 'required|array',
            'breaks' => 'nullable|string',
        ]);

        $breaks = [];

        if (! empty($validated['breaks'])) {
            $breaks = explode(',', $validated['breaks']);
        }

        $this->firestore->update('doctors', $uid, [
            'workingDays' => $validated['workingDays'],
            'workingHours' => $validated['workingHours'],
            'breaks' => $breaks,
            'consultationFee' => intval($validated['consultationFee']),
        ]);

        return redirect()
            ->back()
            ->with('success', __('app.flash.timings_updated'));
    }

    public function markRead($id)
    {
        $this->firestore->update('conversations', $id, [
            'doctorUnreadCount' => 0,
            'lastReadByDoctor' => now(),
        ]);

        $messages = $this->firestore->query('messages', [
            ['field' => 'conversationId', 'op' => '=', 'value' => $id],
            ['field' => 'receiverId', 'op' => '=', 'value' => current_user()['uid']],
        ], null, null, 'timestamp', 'ASC');

        foreach ($messages['documents'] as $message) {
            $this->firestore->update('messages', $message['id'], [
                'isRead' => true,
            ]);
        }

        return true;
    }

    public function deleteConversation($id)
    {
        $uid = current_user()['uid'];
        $conversation = $this->firestore->find('conversations', $id);

        if (! $conversation || ($conversation['doctorId'] ?? '') !== $uid) {
            return response()->json(['success' => false], 404);
        }

        $this->firestore->update('conversations', $id, ['deletedByDoctor' => true]);

        if ($conversation['deletedByPatient'] ?? false) {
            $this->firestore->permanentlyDeleteConversation($id);
        }

        return response()->json(['success' => true]);
    }

    private function normalizeConversation(array $conversation): array
    {
        return array_merge([
            'doctorName' => '',
            'doctorSpecialty' => '',
            'patientName' => '',
            'patientAge' => '',
            'patientGender' => '',
            'doctorUnreadCount' => 0,
            'patientUnreadCount' => 0,
            'unreadCount' => 0,
            'lastMessage' => '',
            'lastMessageSender' => '',
            'lastMessageTime' => null,
            'lastReadByDoctor' => null,
            'lastReadByPatient' => null,
        ], $conversation);
    }

    public function payout()
    {
        $user = current_user();

        $stripeSetupComplete = false;

        if (
            isset($user['stripeAccountId']) &&
            isset($user['stripeAccountStatus']) &&
            isset($user['stripeDetailsSubmitted']) &&
            isset($user['stripeOnboardingComplete']) &&
            ! empty($user['stripeAccountId']) &&
            $user['stripeAccountStatus'] === 'active' &&
            $user['stripeDetailsSubmitted'] === true &&
            $user['stripeOnboardingComplete'] === true
        ) {
            $stripeSetupComplete = true;
        }

        return view('doctor.payout', [
            'stripeSetupComplete' => $stripeSetupComplete,
        ]);
    }

    public function setupPayout()
    {
        $user = current_user();

        Stripe::setApiKey(config('services.stripe.secret'));

        try {

            if (! isset($user['stripeAccountId']) || ! $user['stripeAccountId'] || $user['stripeAccountId'] == '' || $user['stripeAccountId'] == null) {

                $account = Account::create([
                    'type' => 'express',
                    'country' => 'US', // change dynamically if needed
                    'email' => $user['email'],
                    'capabilities' => [
                        'transfers' => ['requested' => true],
                    ],
                ]);

                $this->firestore->update('doctors', $user['uid'], [
                    'stripeAccountId' => $account->id,
                    'stripeAccountStatus' => $account->charges_enabled ? 'active' : 'pending',
                    'stripeDetailsSubmitted' => $account->details_submitted,
                    'stripeOnboardingComplete' => false,
                    'stripeAccountCreatedAt' => now(),
                ]);

                $stripeAccountId = $account->id;

            } else {

                $stripeAccountId = $user['stripeAccountId'];
            }
            // Create onboarding link
            $accountLink = AccountLink::create([
                'account' => $stripeAccountId,
                'refresh_url' => route('doctor.payout'),
                'return_url' => route('doctor.payout.complete'),
                'type' => 'account_onboarding',
            ]);

            return redirect($accountLink->url);

        } catch (\Exception $e) {
            Log::error('Stripe onboarding error: '.$e->getMessage());

            return back()->with('error', $e->getMessage());
        }
    }

    public function payoutComplete()
    {
        $user = current_user();

        Stripe::setApiKey(config('services.stripe.secret'));

        $account = Account::retrieve($user['stripeAccountId']);

        $this->firestore->update('doctors', $user['uid'], [
            'stripeAccountStatus' => $account->charges_enabled ? 'active' : 'pending',
            'stripeDetailsSubmitted' => $account->details_submitted,
            'stripeOnboardingComplete' => (
                $account->details_submitted &&
                $account->charges_enabled &&
                $account->payouts_enabled
            ),
        ]);

        return redirect()
            ->route('doctor.payout')
            ->with('success', __('app.flash.payout_setup_completed'));
    }

    public function completeAppointment($id)
    {
        $appointment = $this->firestore->find('appointments', $id);

        $this->firestore->update('appointments', $id, [
            'status' => 'completed',
            'completedAt' => now()->toDateTimeString(),
            'updatedAt' => now()->toDateTimeString(),
        ]);

        if ($appointment) {
            $patient = $this->firestore->find('patients', $appointment['patientId'] ?? '');
            $email = $patient['email'] ?? null;
            if ($email) {
                try {
                    Mail::to($email)->send(new AppointmentCompleted($appointment));
                    if (empty($appointment['reviewReminderCount'])) {
                        $this->firestore->update('appointments', $id, [
                            'reviewReminderCount' => 1,
                            'lastReviewEmailAt' => now()->toDateTimeString(),
                            'updatedAt' => now()->toDateTimeString(),
                        ]);
                    }
                } catch (\Throwable $e) {
                    Log::error('appointment-completed-email-failed', [
                        'appointment' => $id,
                        'email' => $email,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        $report = DoctorReportController::createFromAppointment($this->firestore, $appointment);

        return redirect()
            ->route('doctor.reports.edit', $report['id'])
            ->with('success', __('app.flash.appointment_completed_fill_report'));
    }

    public function acceptAppointment($id)
    {
        $appointment = $this->firestore->find('appointments', $id);

        // Payment confirms a booking; an unpaid one can't be accepted.
        if (! $appointment || ! AppointmentState::isPaid($appointment)) {
            return back()->with('error', __('app.appointments.payment_not_received'));
        }

        $this->firestore->update('appointments', $id, [
            'status' => 'confirmed',
            'confirmedAt' => now(),
            'updatedAt' => now(),
        ]);

        if ($appointment) {
            $patient = $this->firestore->find('patients', $appointment['patientId'] ?? '');
            $email = $patient['email'] ?? null;
            if ($email) {
                try {
                    Mail::to($email)->send(new AppointmentConfirmed($appointment));
                } catch (\Throwable $e) {
                    Log::error('appointment-confirmed-email-failed', [
                        'appointment' => $id,
                        'email' => $email,
                        'error' => $e->getMessage(),
                    ]);
                }
            }
        }

        return back()->with('success', __('app.flash.appointment_accepted'));
    }

    public function toggleAvailability(Request $request)
    {
        $validated = $request->validate([
            'isAvailable' => 'required|boolean',
        ]);

        $uid = current_user()['uid'];

        $this->firestore->update('doctors', $uid, [
            'available' => $validated['isAvailable'] ? true : false,
        ]);

        DoctorDirectory::forget();

        return response()->json(['success' => true, 'isAvailable' => $validated['isAvailable']]);
    }

    public function rescheduleAppointment(Request $request, $id)
    {
        $validated = $request->validate([
            // The new slot's UTC start instant, as returned by the available-slots endpoint.
            'slot' => 'required|string',
        ]);

        $appointment = $this->firestore->find('appointments', $id);

        if (! $appointment || ($appointment['doctorId'] ?? '') !== current_user()['uid']) {
            return response()->json(['success' => false, 'message' => __('app.flash.appointment_not_found')], 404);
        }

        // Block rescheduling within 24 hours of the appointment, except a missed
        // one an admin allowed to be rescheduled (its time has passed).
        $missedReschedule = (CallWindow::missedReview($appointment)['decision'] ?? null) === 'reschedule_allowed';
        $apptStart = AppointmentTime::startUtc($appointment);
        if (! $missedReschedule && $apptStart && $apptStart->lte(now()->addHours(24))) {
            return response()->json(['success' => false, 'message' => __('app.flash.cannot_reschedule_24h')], 422);
        }

        $newStart = AppointmentTime::toUtc($validated['slot']);

        // The service recomputes the doctor's real availability (ignoring this
        // appointment's own slot) and reserves the new slot in a transaction.
        // Reschedule emails (patient + doctor) are sent by the Firestore
        // onAppointmentStatusChanged Cloud Function when startTimeUTC changes.
        try {
            if (! $newStart) {
                throw new SlotUnavailableException;
            }
            $fields = $this->availabilityService->reschedule($id, $appointment, $newStart);
        } catch (SlotUnavailableException) {
            return response()->json(['success' => false, 'message' => __('app.flash.slot_unavailable_choose_another')], 422);
        }

        $local = AppointmentTime::forViewer($fields, current_user()['timezone'] ?? null);

        return response()->json([
            'success' => true,
            'formattedDate' => $local['date'],
            'startTime' => AppointmentTime::clock($local['start']),
            'endTime' => AppointmentTime::clock($local['end']),
        ]);
    }
}
