<?php

namespace App\Http\Controllers;

use App\Models\Firestore\Appointment;
use App\Models\Firestore\AppSetting;
use App\Models\Firestore\Doctor;
use App\Services\DoctorAvailabilityService;
use App\Exceptions\SlotUnavailableException;
use App\Services\FirestoreService;
use App\Support\AppointmentTime;
use Carbon\Carbon;
use Flutterwave\Flutterwave;
use Illuminate\Http\Request;
use Kreait\Firebase\Contract\Storage;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Stripe;

class BookingController extends Controller
{
    protected $doctors;

    protected $appSetting;

    protected $appointments;

    protected $availabilityService;

    const STRIPE_FEE_PERCENT = 4;

    /** Lowest consultation fee (USD) a booking can be paid with; doctors below it can't be booked. */
    const MIN_CONSULTATION_FEE = 1;

    public function __construct(Doctor $doctors, AppSetting $appSetting, Appointment $appointments, DoctorAvailabilityService $availabilityService)
    {
        $this->doctors = $doctors;
        $this->appSetting = $appSetting;
        $this->appointments = $appointments;
        $this->availabilityService = $availabilityService;
    }

    public function BookingSlots($id)
    {
        $result = $this->availabilityService->getAvailability($id, null, current_user()['timezone'] ?? null);

        if (! $result) {
            return redirect()
                ->back()
                ->with('error', __('app.flash.doctor_no_availability_later'));
        }

        $doctor = $result['doctor'];

        if ((float) ($doctor['consultationFee'] ?? 0) < self::MIN_CONSULTATION_FEE) {
            return redirect()
                ->back()
                ->with('error', __('app.flash.doctor_fee_not_set'));
        }

        $availability = $result['availability'];
        $timezone = $result['timezone'];
        $title = 'Select Available Slots';

        return view('booking', compact('doctor', 'title', 'availability', 'timezone'));
    }

    /**
     * JSON list of a doctor's open slots for the next 7 days in the signed-in
     * user's timezone, optionally excluding one appointment's own slot (used
     * when rescheduling it).
     */
    public function availableSlots(Request $request, $id)
    {
        $result = $this->availabilityService->getAvailability($id, $request->query('exclude'), current_user()['timezone'] ?? null);

        if (! $result) {
            return response()->json([
                'success' => false,
                'message' => __('app.flash.doctor_no_availability_yet'),
            ], 422);
        }

        return response()->json([
            'success' => true,
            'availability' => $result['availability'],
            'timezone' => $result['timezone'],
        ]);
    }

    public function processBooking(Request $request)
    {
        $validated = $request->validate([
            'doctor_id' => 'required',
            'doctor_name' => 'required',
            'name' => 'required|string|max:255',
            'phone' => 'required|string|max:20',
            'email' => 'required|email',
            'selected_slot' => 'required|string',
            'selected_date' => 'required|string',
            'payment_gateway' => 'required|in:stripe,flutterwave',
            'symptoms' => 'nullable|string',
            'documents' => 'nullable|array',
            'documents.*' => 'nullable|file|max:10240',
            'problem' => 'nullable|string',
        ]);
        $firestore = app(FirestoreService::class);

        $user = current_user();

        // selected_slot is the slot's UTC start instant (e.g. "2026-10-05T13:00:00Z").
        $requestedStart = AppointmentTime::toUtc($validated['selected_slot']);
        $slot = $requestedStart
            ? $this->availabilityService->findOpenSlot($validated['doctor_id'], $requestedStart)
            : null;

        // Rejects stale/tampered submissions, slots that have passed and slots booked meanwhile.
        if (! $slot) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', __('app.flash.slot_unavailable_choose_different'));
        }

        $doctor = $slot['doctor'];

        // The fee always comes from the doctor's record, never from the form,
        // so a tampered request can't book for $0 (or any other amount).
        $consultationFee = (float) ($doctor['consultationFee'] ?? 0);

        if ($consultationFee < self::MIN_CONSULTATION_FEE) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', __('app.flash.doctor_fee_not_set'));
        }

        $documentId = uniqid();

        $documentUrls = [];

        if ($request->hasFile('documents')) {
            /** @var Storage $storage */
            $storage = app('firebase.storage');
            $bucket = $storage->getBucket();

            foreach ($request->file('documents') as $file) {
                $fileName = time().'_'.uniqid().'_'.$file->getClientOriginalName();
                $filePath = "appointment_documents/{$documentId}/{$fileName}";

                $bucket->upload(
                    fopen($file->getRealPath(), 'r'),
                    [
                        'name' => $filePath,
                        'predefinedAcl' => 'publicRead',
                    ]
                );

                $documentUrls[] = 'https://storage.googleapis.com/'.$bucket->name().'/'.$filePath;
            }
        }
        $stripeFee = round($consultationFee * (self::STRIPE_FEE_PERCENT / 100), 2);
        $settings = $firestore->find('app_settings', 'payment') ?? [];
        $commission = (float) ($settings['defaultPlatformFeePercent'] ?? 40);
        $transferAmount = (int) round($consultationFee * (1 - $commission / 100) * 100); // cents
        $netAmount = round($transferAmount / 100, 2);
        $platformFee = round($consultationFee - $netAmount, 2);
        $appointmentData = [
            'id' => $documentId,
            'doctorId' => $validated['doctor_id'],
            'doctorName' => $validated['doctor_name'],
            'patientId' => $user['uid'],
            'patientName' => $validated['name'],
            'phone' => $validated['phone'],
            'email' => $validated['email'],
            ...AppointmentTime::buildFields(
                $slot['start'],
                $slot['end'],
                $doctor['timezone'] ?? 'UTC',
                $user['timezone'] ?? 'UTC',
            ),
            'amount' => $consultationFee,
            'paymentMethod' => $validated['payment_gateway'] === 'stripe' ? 'Debit Card' : 'Flutterwave',
            'symptoms' => $validated['symptoms'],
            'notes' => $validated['problem'],
            'documentUrls' => $documentUrls,
            'status' => 'pending',
            'createdAt' => now(),
            'updatedAt' => now(),
            'totalAmount' => $consultationFee + $stripeFee,
            'transactionFee' => $stripeFee ?? 0,
            'platformFeePercent' => $commission ?? 40,
            'doctorAmount' => $netAmount ?? 0,
            'platformCommission' => $platformFee ?? 0,
        ];

        try {
            // Unpaid until Stripe/Flutterwave confirms, so the slot is only held for 30 minutes.
            $this->availabilityService->reserve($documentId, $validated['doctor_id'], $slot['start'], $slot['end'], $appointmentData, isNew: true,
                holdExpiresAt: now('UTC')->addMinutes(AppointmentTime::UNPAID_HOLD_MINUTES));
        } catch (SlotUnavailableException) {
            return redirect()
                ->back()
                ->withInput()
                ->with('error', __('app.flash.slot_unavailable_choose_different'));
        }

        $appointment = $firestore->find('appointments', $documentId);

        // Redirect based on selected gateway
        if ($validated['payment_gateway'] === 'stripe') {
            return $this->initiateStripePayment($appointment);
        } else {
            return $this->initiateFlutterwavePayment($appointment);
        }
    }

    private function initiateStripePayment($bookingData)
    {
        session(['pending_booking_doctor_id' => $bookingData['doctorId']]);

        Stripe::setApiKey(config('services.stripe.secret'));

        $consultationFee = (float) $bookingData['amount'];
        $stripeFee = round($consultationFee * (self::STRIPE_FEE_PERCENT / 100), 2);

        $lineItems = [[
            'price_data' => [
                'currency' => 'usd',
                'product_data' => [
                    'name' => 'Doctor Consultation',
                    'description' => 'Appointment with Dr. '.$bookingData['doctorName'],
                ],
                'unit_amount' => (int) round($consultationFee * 100),
            ],
            'quantity' => 1,
        ]];

        if ($stripeFee > 0) {
            $lineItems[] = [
                'price_data' => [
                    'currency' => 'usd',
                    'product_data' => [
                        'name' => 'Stripe Payment Processing Fee',
                        'description' => self::STRIPE_FEE_PERCENT.'% card processing fee',
                    ],
                    'unit_amount' => (int) round($stripeFee * 100),
                ],
                'quantity' => 1,
            ];
        }

        $checkoutSession = StripeSession::create([
            'payment_method_types' => ['card'],
            'line_items' => $lineItems,
            'mode' => 'payment',
            // The slot is only held for 30 minutes; Stripe's minimum session length is 30
            // minutes, plus a minute so server clock skew can't make Stripe reject it.
            'expires_at' => time() + 31 * 60,
            'success_url' => route('booking.success').'?session_id={CHECKOUT_SESSION_ID}',
            'cancel_url' => route('booking.cancel'),
            'metadata' => [
                'booking_id' => $bookingData['id'],
            ],
        ]);

        return redirect($checkoutSession->url);
    }

    private function initiateFlutterwavePayment($bookingData)
    {
        session(['pending_booking_doctor_id' => $bookingData['doctorId']]);

        $flutterwave = new Flutterwave(config('services.flutterwave.secretKey'));

        $payload = [
            'tx_ref' => uniqid(),
            'amount' => $bookingData['amount'],
            'currency' => 'USD',
            'redirect_url' => route('flutterwave.callback'),
            'customer' => [
                'email' => $bookingData['email'],
                'name' => $bookingData['name'],
            ],
        ];

        $response = $flutterwave->payments()->create($payload);

        if ($response['status'] === 'success') {
            return redirect($response['data']['link']);
        }
    }

    public function paymentSuccess(Request $request)
    {
        $sessionId = $request->get('session_id');

        if (! $sessionId) {
            return redirect()->route('booking.cancel');
        }

        Stripe::setApiKey(config('services.stripe.secret'));

        try {
            $session = StripeSession::retrieve($sessionId);

            if ($session->payment_status !== 'paid') {
                return redirect()->route('booking.cancel');
            }

            $bookingId = $session->metadata->booking_id;
            $appointment = $this->appointments->find($bookingId);

            // Only confirm when Stripe actually charged the appointment's full total.
            $expectedCents = (int) round((float) ($appointment['totalAmount'] ?? 0) * 100);

            if (! $appointment || $expectedCents < self::MIN_CONSULTATION_FEE * 100 || (int) $session->amount_total < $expectedCents) {
                return redirect()->route('booking.cancel');
            }

            session()->forget('pending_booking_doctor_id');

            $this->appointments->update($bookingId, [
                'status' => 'confirmed',
                'paymentStatus' => 'completed',
                'paymentMethod' => 'Stripe',
                'paymentIntentId' => $session->payment_intent,
                'stripeSessionId' => $session->id,
                'paymentCompletedAt' => now(),
            ]);

            // The booking emails (patient and doctor) are sent by the
            // onAppointmentStatusChanged Cloud Function, which sees this
            // payment and calls /api/appointments/{id}/notify-status?booked=true
            // — the same path as bookings made in the app.

            return view('booking-success', ['booking_id' => $bookingId, 'appointment' => $appointment]);

        } catch (\Exception $e) {
            return redirect()->route('booking.cancel');
        }
    }

    public function paymentCancel()
    {
        $doctorId = session('pending_booking_doctor_id');
        session()->forget('pending_booking_doctor_id');

        if ($doctorId) {
            return redirect()
                ->route('booking', ['id' => $doctorId])
                ->with('error', __('app.flash.payment_cancelled_retry'));
        }

        return redirect()->route('doctors')->with('error', __('app.flash.payment_cancelled'));
    }

    public function flutterwaveCallback(Request $request)
    {
        $transactionId = $request->query('transaction_id');

        $flutterwave = new Flutterwave(config('services.flutterwave.secretKey'));

        $transaction = $flutterwave->transactions()->verify($transactionId);

        if ($transaction['status'] === 'success') {
            return redirect()->route('booking.success');
        }

        return redirect()->route('booking.cancel');
    }
}
