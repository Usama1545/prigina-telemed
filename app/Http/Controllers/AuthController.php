<?php

namespace App\Http\Controllers;

use App\Mail\EmailVerification;
use App\Mail\PasswordReset;
use App\Services\CountriesOfPracticeService;
use App\Services\FirebaseAuthService;
use App\Services\FirebaseSession;
use App\Services\FirestoreService;
use App\Support\CountriesOfPractice;
use Carbon\Carbon;
use Google\Cloud\Firestore\FirestoreClient;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Kreait\Firebase\Contract\Storage;
use Kreait\Firebase\Exception\Auth\UserNotFound;
use Symfony\Component\Intl\Countries;

class AuthController extends Controller
{
    protected $firestore;

    public function __construct()
    {
        $this->firestore = new FirestoreClient([
            'projectId' => config('services.firebase.project_id'),
            'keyFilePath' => storage_path('app/firebase/firebase_credentials.json'),
        ]);
    }

    public function login(Request $request)
    {
        $idToken = $request->token;

        $authService = app(FirebaseAuthService::class);
        $firestore = app(FirestoreService::class);

        try {
            $verified = $authService->verifyToken($idToken);
        } catch (\Exception $e) {
            return response()->json(['error' => 'Invalid token'], 401);
        }

        $uid = $verified->claims()->get('sub');
        $email = $verified->claims()->get('email');
        $name = $verified->claims()->get('name');

        $doctor = $firestore->find('doctors', $uid);
        $patient = $firestore->find('patients', $uid);

        if ($doctor) {

            // Doctor account disabled
            if (($doctor['isActive'] ?? false) === false) {

                return response()->json([
                    'error' => __('app.flash.account_deactivated'),
                ], 403);
            }

            // pendingReverification: a verified doctor whose new or changed
            // Country of Practice awaits admin review can still log in.
            if (($doctor['isVerified'] ?? false) === false && ($doctor['pendingReverification'] ?? false) !== true) {
                return response()->json([
                    'error' => ! empty($doctor['rejectionReason']) ? $doctor['rejectionReason']
                        : 'Your account is currently pending verification by our team.',
                ], 403);
            }

            $role = 'doctor';
            $userData = $doctor;
        } elseif ($patient) {
            if (($patient['isActive'] ?? false) === false) {

                return response()->json([
                    'error' => __('app.flash.account_deactivated'),
                ], 403);
            }

            $role = 'patient';
            $userData = $patient;
        } else {
            $role = 'patient';

            $firestore->createWithId('patients', $uid, [
                'email' => $email,
                'created_at' => now(),
                // First sign-in on the website (e.g. Google): mark it as web,
                // since a missing field is shown as App in the admin panel.
                'register_platform' => 'web',
            ]);

            $userData = [
                'email' => $email,
            ];
        }

        $authService->setCustomClaims($uid, ['role' => $role]);

        $supported = ['en', 'fr', 'es'];
        $userLang = $userData['lang'] ?? null;
        if (! in_array($userLang, $supported, true)) {
            $userLang = null;
        }

        try {
            app(FirebaseSession::class)->logIn($request, $idToken, $uid, [
                'auth_role' => $role,
                'auth_user' => [
                    'name' => $name,
                    'email' => $email,
                ],
                'user_lang' => $userLang,
                'locale' => $userLang ?? session('locale'),
            ]);
        } catch (\Throwable $e) {
            report($e);

            return response()->json(['error' => __('app.login.err_login_failed')], 401);
        }

        return response()->json([
            'message' => 'Login successful',
            'role' => $role,
        ]);
    }

    public function dashboard()
    {
        $user = current_user();

        if (! $user) {
            return redirect('/login');
        }

        $role = session('auth_role');

        if ($role === 'patient') {
            return redirect('/patient/dashboard');
        } elseif ($role === 'doctor') {
            return redirect('/doctor/dashboard');
        }

        return redirect('/login');
    }

    public function profile(Request $request)
    {
        $user = current_user();

        if (! $user) {
            return redirect('/login');
        }
        $role = session('auth_role');
        if ($role === 'patient') {
            return redirect('/patient/profile');
        } elseif ($role === 'doctor') {
            return redirect('/doctors/profile');
        } else {
            return redirect('/login');
        }
    }

    public function logout(Request $request)
    {
        app(FirebaseSession::class)->logOut($request);

        // signed_out tells the login page to sign the Firebase JS SDK out too.
        return redirect()->route('login', ['signed_out' => 1]);
    }

    /**
     * Who is logged in, for the page's auth check. Also checks the login
     * hasn't been revoked, and signs the browser out if it has.
     */
    public function status(Request $request)
    {
        $session = app(FirebaseSession::class);
        $state = $session->resolve($request);

        if ($state && ! $session->stillValid($request)) {
            $session->signOut($request);
            $state = null;
        }

        return response()
            ->json($state ? [
                'authenticated' => true,
                'uid' => $state['uid'],
                'role' => $state['role'],
                'expires_in' => max(0, $state['expires_at'] - time()),
            ] : ['authenticated' => false])
            ->header('Cache-Control', 'no-store, private');
    }

    public function forgotPassword(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
        ]);

        try {
            $link = app(FirebaseAuthService::class)
                ->getPasswordResetLink($request->email);

            Mail::to($request->email)
                ->send(new PasswordReset($link));

        } catch (UserNotFound $e) {
            // Keep the response generic so the form does not reveal registered emails.
        } catch (\Throwable $e) {
            report($e);
        }

        return back()->with(
            'status',
            'a password reset link has been sent. Please check your email.'
        );
    }

    public function doctorRegister()
    {
        $firestore = app(FirestoreService::class);

        $specializations = $firestore->get('categories');

        return view('doctor.register', compact('specializations'));
    }

    public function registerDoctor(Request $request, CountriesOfPracticeService $countriesOfPractice)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email',
            'phone' => 'required',
            'qualification' => 'required|array|min:1',
            'experience' => 'required|string',
            'specializations' => 'required|array|min:1',
            'password' => 'required|confirmed|min:6',
            'degree_certificate' => 'required|file|mimes:jpg,jpeg,png,pdf',
            'id_proof' => 'required|file|mimes:jpg,jpeg,png,pdf',
            'clinic_registration' => 'nullable|file|mimes:jpg,jpeg,png,pdf',
            // Countries of Practice: one entry per country, each with its licence.
            ...$countriesOfPractice->rules(documentRequired: true),
        ], $countriesOfPractice->messages());

        // Before creating the account: a licence can't be registered twice in one country.
        $countriesOfPractice->assertLicensesAvailable($request->input('practice', []), null);

        $firestore = app(FirestoreService::class);

        $authService = app(FirebaseAuthService::class);

        $firebaseUser = $authService->createUser([
            'name' => $request->name,
            'email' => $request->email,
            'password' => $request->password,
            'claims' => [
                'role' => 'doctor',
            ],
        ]);

        if (! $firebaseUser['success']) {

            return response()->json([
                'message' => $firebaseUser['message'],
                'errors' => [
                    'email' => [$firebaseUser['message']],
                ],
            ], 422);
        }

        $uid = $firebaseUser['uid'];

        try {
            $data = $request->except([
                'degree_certificate',
                'id_proof',
                'clinic_registration',
                'practice',
            ]);

            if ($request->hasFile('degree_certificate')) {
                $degree_certificate = $request->file('degree_certificate');
                $filePath = "doctor_documents/{$uid}/degree_certificate.{$degree_certificate->getClientOriginalExtension()}";

                /** @var Storage $storage */
                $storage = app('firebase.storage');
                $bucket = $storage->getBucket();

                $bucket->upload(
                    fopen($degree_certificate->getRealPath(), 'r'),
                    [
                        'name' => $filePath,
                        'predefinedAcl' => 'publicRead',
                    ]
                );

                $data['documentUrls']['degree_certificate'] = 'https://storage.googleapis.com/'.$bucket->name().'/'.$filePath;
            }

            if ($request->hasFile('id_proof')) {
                $id_proof = $request->file('id_proof');
                $filePath = "doctor_documents/{$uid}/id_proof.{$id_proof->getClientOriginalExtension()}";

                /** @var Storage $storage */
                $storage = app('firebase.storage');
                $bucket = $storage->getBucket();

                $bucket->upload(
                    fopen($id_proof->getRealPath(), 'r'),
                    [
                        'name' => $filePath,
                        'predefinedAcl' => 'publicRead',
                    ]
                );

                $data['documentUrls']['id_proof'] = 'https://storage.googleapis.com/'.$bucket->name().'/'.$filePath;
            }

            if ($request->hasFile('clinic_registration')) {
                $clinic_registration = $request->file('clinic_registration');
                $filePath = "doctor_documents/{$uid}/clinic_registration.{$clinic_registration->getClientOriginalExtension()}";

                /** @var Storage $storage */
                $storage = app('firebase.storage');
                $bucket = $storage->getBucket();

                $bucket->upload(
                    fopen($clinic_registration->getRealPath(), 'r'),
                    [
                        'name' => $filePath,
                        'predefinedAcl' => 'publicRead',
                    ]
                );

                $data['documentUrls']['clinic_registration'] = 'https://storage.googleapis.com/'.$bucket->name().'/'.$filePath;
            }

            $data['password'] = bcrypt($request->password);

            $data['uid'] = $uid;
            $data['role'] = 'doctor';
            $data['breaks'] = [];
            $data['createdAt'] = now();
            $data['documentsStatus'] = 'uploaded'; // Default status, can be updated by doctor later
            $data['consultationFee'] = 0; // Default fee, can be updated by doctor later
            $data['documentsUploadedAt'] = now(); // Default fee, can be updated by doctor later
            $data['isActive'] = true; // Default fee, can be updated by doctor later
            $data['isEmailVerified'] = false; // Default fee, can be updated by doctor later
            $data['isTopDoctor'] = false; // Default fee, can be updated by doctor later
            $data['isVerified'] = false; // Default fee, can be updated by doctor later
            $data['rating'] = 0; // Default fee, can be updated by doctor later
            $data['rejectionReason'] = ''; // Default fee, can be updated by doctor later
            $data['slotDuration'] = 30; // Default fee, can be updated by doctor later
            $data['status'] = 'pending'; // Default fee, can be updated by doctor later
            $data['timezone'] = $request->timezone ?? 'UTC'; // Default fee, can be updated by doctor later
            $data['totalReviews'] = 0; // Default fee, can be updated by doctor later
            $data['workingDays'] = []; // Default fee, can be updated by doctor later
            $data['workingHours'] = []; // Default fee, can be updated by doctor later
            $data['updatedAt'] = now(); // Default fee, can be updated by doctor later
            $data['available'] = false; // Default fee, can be updated by doctor later
            $data['specializations'] = $request->specializations; // Default fee, can be updated by doctor later
            $data['register_platform'] = 'web'; // register_platform: web, app

            // Countries of Practice, each pending admin review, with its licence document.
            $entries = $countriesOfPractice->entriesFromSignup(
                $request->input('practice', []),
                $request->file('practice', []),
                $uid,
            );
            $practice = CountriesOfPractice::fields($entries);
            if (isset($practice['documentUrls']['medical_license'])) {
                $data['documentUrls']['medical_license'] = $practice['documentUrls']['medical_license'];
            }
            unset($practice['documentUrls']);
            $data = [...$data, ...$practice];

            $firestore->createWithId('doctors', $uid, $data);
            $countriesOfPractice->reserveLicenses($entries, $uid);
        } catch (\Throwable $e) {
            report($e);

            try {
                $authService->deleteUser($uid);
            } catch (\Throwable $deleteException) {
                report($deleteException);
            }

            return response()->json([
                'message' => __('app.flash.registration_incomplete'),
            ], 500);
        }

        return response()->json([
            'success' => true,
            'email' => $request->email,
            'password' => $request->password,
        ], 200);
    }

    public function registerPatient(Request $request)
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|email',
            'phone' => 'required',
            'dob' => 'required|date',
            'gender' => 'required|string',
            'password' => 'required|confirmed|min:6',
            'countryOfResidence' => ['required', 'string', 'size:2', fn ($attr, $value, $fail) => Countries::exists(strtoupper((string) $value)) || $fail(__('app.country_of_residence.invalid'))],
        ]);

        $firestore = app(FirestoreService::class);

        $authService = app(FirebaseAuthService::class);

        $firebaseUser = $authService->createUser([
            'name' => $request->name,
            'email' => $request->email,
            'password' => $request->password,
            'claims' => [
                'role' => 'patient',
            ],
        ]);

        if (! $firebaseUser['success']) {

            return response()->json([
                'message' => $firebaseUser['message'],
                'errors' => [
                    'email' => [$firebaseUser['message']],
                ],
            ], 422);
        }

        $uid = $firebaseUser['uid'];

        $data['password'] = bcrypt($request->password);

        $data['uid'] = $uid;
        $data['role'] = 'patient';
        $data['email'] = $request->email;
        $data['name'] = $request->name;
        $data['phone'] = $request->phone;
        $data['dob'] = $request->dob;
        $data['gender'] = $request->gender;
        // Doctors are listed for patients by this country (their Countries of Practice).
        $data['countryOfResidence'] = strtoupper($request->countryOfResidence);
        $data['createdAt'] = now();
        $data['isActive'] = true; // Default fee, can be updated by doctor later
        $data['isEmailVerified'] = false; // Default fee, can be updated by doctor later
        $data['timezone'] = $request->timezone ?? 'UTC'; // Default fee, can be updated by doctor later
        $data['updatedAt'] = now(); // Default fee, can be updated by doctor later
        $data['medicalConditions'] = ''; // Default fee, can be updated by doctor later
        $data['photoUrl'] = null; // Default fee, can be updated by doctor later
        $data['bloodGroup'] = 'Not Set'; // Default fee, can be updated by doctor later
        $data['allergies'] = 'None'; // Default fee, can be updated by doctor later
        $data['height'] = ''; // Default fee, can be updated by doctor later
        $data['weight'] = ''; // Default fee, can be updated by doctor later
        $data['register_platform'] = 'web'; // register_platform: web, app
        $data['age'] = $request->dob ? Carbon::parse($request->dob)->age : null; // Default fee, can be updated by doctor later

        $firestore->createWithId('patients', $uid, $data);

        return response()->json([
            'success' => true,
            'email' => $request->email,
            'password' => $request->password,
        ], 200);
    }

    public function googlePatientRegister(Request $request)
    {
        try {

            $idToken = $request->token;

            $verifiedIdToken =
                app('firebase.auth')->verifyIdToken($idToken);

            $uid = $verifiedIdToken->claims()->get('sub');

            $firebaseUser =
                app('firebase.auth')->getUser($uid);

            $email = $firebaseUser->email;

            $name = $firebaseUser->displayName;

            $photo = $firebaseUser->photoUrl;

            $phone = $firebaseUser->phoneNumber;

            $firestoreService = app(FirestoreService::class);

            $existing = $firestoreService->first(
                'users',
                [['field' => 'email', 'op' => '=', 'value' => $email]]
            );

            if (! $existing) {

                $userData = [
                    'uid' => $uid,
                    'name' => $name,
                    'email' => $email,
                    'phone' => $phone,
                    'photoUrl' => $photo,
                    'role' => 'patient',
                    'provider' => 'google',
                    'status' => 'active',
                    'createdAt' => now()->timestamp,
                    'register_platform' => 'web',
                ];

                $firestoreService->createWithId(
                    'users',
                    $uid,
                    $userData
                );

                $existing = $userData;
            }

            session([
                'firebase_user' => $existing,
            ]);

            return response()->json([
                'success' => true,
                'redirect' => '/patient/dashboard',
            ]);

        } catch (\Exception $e) {

            return response()->json([
                'message' => $e->getMessage(),
            ], 500);
        }
    }

    public function createUser(array $data)
    {
        try {

            $user = $this->auth->createUser([
                'email' => $data['email'],
                'password' => $data['password'],
                'displayName' => $data['name'] ?? null,
                'emailVerified' => $data['emailVerified'] ?? false,
                'disabled' => false,
            ]);

            // Optional custom claims
            if (! empty($data['claims'])) {
                $this->auth->setCustomUserClaims(
                    $user->uid,
                    $data['claims']
                );
            }

            return [
                'success' => true,
                'uid' => $user->uid,
                'user' => $user,
            ];

        } catch (\Throwable $e) {

            return [
                'success' => false,
                'message' => $e->getMessage(),
            ];
        }
    }

    public function resendVerificationEmail(Request $request)
    {
        try {
            $link = app(FirebaseAuthService::class)
                ->getEmailVerificationLink($request->email);

            Mail::to($request->email)
                ->send(new EmailVerification($link));

            return response()->json([
                'success' => true,
            ]);
        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => $e->getMessage(),
            ]);
        }
    }
}
