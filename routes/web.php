<?php

use App\Http\Controllers\AuthController;
use App\Http\Controllers\BookingController;
use App\Http\Controllers\CallController;
use App\Http\Controllers\Doctor\DoctorProfileController;
use App\Http\Controllers\Doctor\DoctorReportController;
use App\Http\Controllers\DoctorController;
use App\Http\Controllers\HelpSupportController;
use App\Http\Controllers\IndexController;
use App\Http\Controllers\Patient\PatientReportController;
use App\Http\Controllers\PatientController;
use App\Http\Controllers\ReviewController;
use Illuminate\Support\Facades\Route;

Route::post('/auth/login', [AuthController::class, 'login']);
Route::get('/auth/status', [AuthController::class, 'status'])->name('auth.status');

Route::get('/lang/{locale}', function (string $locale) {
    $supported = ['en', 'fr', 'es', 'ar'];
    if (! in_array($locale, $supported, true)) {
        $locale = 'en';
    }
    session(['locale' => $locale]);

    if (session('auth_uid')) {
        $uid        = session('auth_uid');
        $collection = session('auth_role') === 'doctor' ? 'doctors' : 'patients';
        try {
            app(\App\Services\FirestoreService::class)->update($collection, $uid, ['lang' => $locale]);
        } catch (\Exception) {
            // non-critical — locale is already stored in session
        }
        session(['user_lang' => $locale]);
    }

    return redirect()->back();
})->name('lang.switch');

Route::get('/', [IndexController::class, 'index'])->name('index');
Route::get('/index', [IndexController::class, 'index'])->name('index-page');

Route::middleware(['firebase.auth'])->group(function () {
    Route::get('{id}/booking-slots', [BookingController::class, 'bookingSlots'])->name('booking');
    Route::get('/doctor/{id}/available-slots', [BookingController::class, 'availableSlots'])->name('doctor.available-slots');
    Route::post('/booking/process', [BookingController::class, 'processBooking'])->name('booking.process');
    Route::get('/booking/success', [BookingController::class, 'paymentSuccess'])->name('booking.success');
    Route::get('/booking/cancel', [BookingController::class, 'paymentCancel'])->name('booking.cancel');
    Route::get('/flutterwave/callback', [BookingController::class, 'flutterwaveCallback'])->name('flutterwave.callback');
    Route::get('/appointment-data-demo', [IndexController::class, 'appointmentDataDemo']);
    Route::get('/dashboard', [AuthController::class, 'dashboard'])->name('dashboard');
    Route::get('/profile', [AuthController::class, 'profile'])->name('profile');
    Route::get('/logout', [AuthController::class, 'logout'])->name('logout');
    Route::get('conversation/{id}/messages', [PatientController::class, 'messages'])->name('conversation.messages');
    // Appointment calls: window state, call record stamps and no-show reports.
    Route::get('/calls/access', [CallController::class, 'access'])->name('calls.access');
    Route::post('/calls/{callId}/zego', [CallController::class, 'attachZego'])->name('calls.zego');
    Route::post('/calls/connected', [CallController::class, 'connected'])->name('calls.connected');
    Route::post('/calls/ended', [CallController::class, 'ended'])->name('calls.ended');
    Route::post('/appointments/{id}/no-show', [CallController::class, 'reportNoShow'])->name('appointments.no-show');

    Route::prefix('patient')->controller(PatientController::class)->group(function () {
        Route::get('/appointment/{id}/cancel', 'cancelAppointment')->name('patient.cancel-appointment');
        Route::get('/appointment-details/{id}', 'appointmentDetails')->name('patient.appointment-details');
        Route::get('/appointments', 'appointments')->name('patient.appointments');
        Route::get('/dashboard', 'dashboard')->name('patient.dashboard');
        Route::get('/profile', 'profile')->name('patient.settings');
        Route::put('/profile', 'update')->name('patient.settings.update');
        Route::post('/profile/photo', 'updatePhoto')->name('patient.settings.photo');
        Route::put('/profile/change-password', 'changePassword')->name('patient.settings.changepassword');
        Route::delete('/profile', 'deleteAccount')->name('patient.settings.destroy');
        Route::get('/conversations', 'conversations')->name('patient.conversations');
        Route::get('/zego-token', 'zegoToken')->name('patient.zego-token');
        Route::get('/conversations/{id}/audio-call', 'audioCall')->name('patient.audio-call');
        Route::get('/conversations/{id}/video-call', 'videoCall')->name('patient.video-call');
        Route::get('/appointments/{id}/video-call', 'appointmentVideoCall')->name('patient.appointment-video-call');
        Route::get('/appointments/{id}/audio-call', 'appointmentAudioCall')->name('patient.appointment-audio-call');
        Route::get('conversation/{doctor_id}/create', 'createConversation')->name('conversation.create');
        Route::post('conversation/{id}/send', 'sendMessage');
        Route::get('conversations/{id}', 'conversations')->name('patient.conversations.show');
        Route::POST('conversation/{id}/mark-read', 'markRead')->name('patient.conversations.mark-read');
        Route::post('conversation/{id}/delete', 'deleteConversation')->name('patient.conversation.delete');
        Route::post('agree/consent', 'agreeToConsent')->name('consent.agree');
        Route::post('/appointment/{id}/delete', 'deleteAppointment')->name('patient.appointment-delete');
        Route::post('/appointment/{id}/pay', 'initiatePayment')->name('patient.appointment-pay');
        Route::post('/appointment/{id}/reschedule', 'rescheduleAppointment')->name('patient.reschedule-appointment');
        Route::get('/help-support', [HelpSupportController::class, 'index'])->name('patient.help-support');
        Route::post('/help-support/ticket', [HelpSupportController::class, 'storeTicket'])->name('patient.help-support.ticket');
        Route::get('/my-tickets', [HelpSupportController::class, 'myTickets'])->name('patient.my-tickets');
    });

    Route::prefix('doctor')->controller(DoctorReportController::class)->group(function () {
        Route::get('/reports', 'index')->name('doctor.reports');
        Route::get('/reports/{id}/edit', 'edit')->name('doctor.reports.edit');
        Route::post('/reports/{id}/save-draft', 'saveDraft')->name('doctor.reports.save-draft');
        Route::post('/reports/{id}/submit', 'submit')->name('doctor.reports.submit');
        Route::get('/reports/{id}/pdf', 'previewPdf')->name('doctor.reports.pdf');
    });

    Route::prefix('patient')->controller(PatientReportController::class)->group(function () {
        Route::get('/reports', 'index')->name('patient.reports');
        Route::get('/reports/{id}', 'show')->name('patient.reports.show');
        Route::get('/reports/{id}/pdf', 'pdf')->name('patient.reports.pdf');
    });

    Route::prefix('doctor')->controller(DoctorProfileController::class)->group(function () {
        Route::get('/zego-token', 'zegoToken')->name('doctor.zego-token');
        Route::get('/appointment/{id}/cancel', 'cancelAppointment')->name('doctor.cancel-appointment');
        Route::get('/appointment/{id}/complete', 'completeAppointment')->name('doctor.complete-appointment');
        Route::get('/appointment/{id}/accept', 'acceptAppointment')->name('doctor.accept-appointment');
        Route::get('/appointment-details/{id}', 'appointmentDetails')->name('doctor.appointment-details');
        Route::get('/appointments', 'appointments')->name('doctor.appointments');
        Route::get('/dashboard', 'dashboard')->name('doctor.dashboard');
        Route::get('/', 'dashboard')->name('doctor.index');
        Route::get('/profile', 'profile')->name('doctor.settings');
        Route::post('/profile', 'update')->name('doctor.settings.update');
        Route::post('/profile/photo', 'updatePhoto')->name('doctor.settings.photo');
        Route::put('/profile/change-password', 'changePassword')->name('doctor.settings.changepassword');
        Route::delete('/profile', 'deleteAccount')->name('doctor.settings.destroy');
        Route::get('/conversations', 'conversations')->name('doctor.conversations');
        Route::get('/available-timings', 'availableTimings')->name('doctor.available-timings');
        Route::post('/update-available', 'updateAvailableTimings')->name('doctor.update-availability');
        Route::get('/conversations/{id}/audio-call', 'audioCall')->name('doctor.audio-call');
        Route::get('/conversations/{id}/video-call', 'videoCall')->name('doctor.video-call');
        Route::get('/appointments/{id}/video-call', 'appointmentVideoCall')->name('doctor.appointment-video-call');
        Route::get('/appointments/{id}/audio-call', 'appointmentAudioCall')->name('doctor.appointment-audio-call');
        Route::get('conversation/{patient_id}/create', 'createConversation')->name('doctor.conversation.create');
        Route::post('conversation/{id}/send', 'sendMessage');
        Route::get('conversations/{id}', 'conversations')->name('doctor.conversations.show');
        Route::POST('conversation/{id}/mark-read', 'markRead')->name('doctor.conversations.mark-read');
        Route::post('conversation/{id}/delete', 'deleteConversation')->name('doctor.conversation.delete');
        Route::get('/payout-setup', 'payout')->name('doctor.payout');
        Route::get('/setup-payout', 'setupPayout')->name('doctor.payout-setup');
        Route::get('/setup-complete', 'payoutComplete')->name('doctor.payout.complete');
        Route::post('/toggle-availability', 'toggleAvailability')->name('doctor.toggle-availability');
        Route::post('/appointment/{id}/reschedule', 'rescheduleAppointment')->name('doctor.reschedule-appointment');
        Route::post('/appointment/{id}/delete', 'deleteAppointment')->name('doctor.appointment-delete');
        Route::get('/help-support', [HelpSupportController::class, 'index'])->name('doctor.help-support');
        Route::post('/help-support/ticket', [HelpSupportController::class, 'storeTicket'])->name('doctor.help-support.ticket');
        Route::get('/my-tickets', [HelpSupportController::class, 'myTickets'])->name('doctor.my-tickets');
    });

});

Route::get('/doctors', [DoctorController::class, 'index'])->middleware(['firebase.auth', 'role:patient'])->name('doctors');
Route::get('/doctor-details/{id}', [DoctorController::class, 'show'])->middleware('role:patient')->name('doctor-details');

Route::get('/about-us', function () {
    return view('about-us');
})->name('about-us');

Route::get('/how-it-works', function () {
    return view('how-it-works');
})->name('how-it-works');

Route::get('/for-patients', function () {
    return view('for-patients');
})->name('for-patients');

Route::get('/forgot-password', function () {
    return view('forgot-password');
})->name('forgot-password');
Route::post('/forgot-password', [AuthController::class, 'forgotPassword'])->name('forgot-password.email');

Route::get('/for-doctors', function () {
    return view('for-doctors');
})->name('for-doctors');

Route::get('/contact-us', function () {
    return view('contact-us');
})->name('contact-us');

Route::post('/contact-us', function (\Illuminate\Http\Request $request) {
    $data = $request->validate([
        'name'    => 'required|string|max:100',
        'email'   => 'required|email|max:150',
        'phone'   => 'nullable|string|max:30',
        'service' => 'nullable|string|max:100',
        'message' => 'required|string|max:2000',
    ]);

    \Illuminate\Support\Facades\Mail::to('info@priginaglobaltelemed.com')
        ->send(new \App\Mail\ContactMail($data));

    return back()->with('success', __('app.contact.success'));
})->name('contact-us.send');

Route::get('/patient-faqs', function () {
    return view('patient-faq');
})->name('patient-faqs');

Route::get('/patient-reviews', function () {
    return view('patient-reviews');
})->name('patient-reviews');

Route::get('/doctor-reviews', function () {
    return view('doctor-reviews');
})->name('doctor-reviews');

Route::get('/doctor-faqs', function () {
    return view('doctor-faqs');
})->name('doctor-faqs');

Route::get('/privacy-policy', function () {
    return view('privacy-policy');
})->name('privacy-policy');

Route::get('/risk-disclaimer', function () {
    return view('refund-policy');
})->name('risk-disclaimer');

Route::get('/legal-notice', function () {
    return view('legal-notice');
})->name('legal-notice');

Route::get('/our-mission', function () {
    return view('our-mission');
})->name('our-mission');

Route::get('/terms-conditions', function () {
    return view('terms-conditions');
})->name('terms-conditions');

Route::get('/register', function () {
    return view('register');
})->name('register');
Route::get('/login', function () {
    return view('login');
})->name('login');

Route::get('/csrf-token', function () {
    return response()->json([
        'token' => csrf_token(),
    ]);
})->name('csrf-token');

Route::get('/verify-email', function () {
    return view('verify-email');
})->name('verify-email');

Route::post('resend-verification-email', [AuthController::class, 'resendVerificationEmail'])->name('resend-verification-email');

Route::get('/doctor-register', [AuthController::class, 'doctorRegister'])->name('doctor-register.form');
Route::post('/doctor-register', [AuthController::class, 'registerDoctor'])->name('doctor-register');
Route::post('/patient-register', [AuthController::class, 'registerPatient'])->name('patient-register');
Route::post(
    '/google-patient-register',
    [AuthController::class, 'googlePatientRegister']
)->name('google-patient-register');
Route::get('/terms-condition', function () {
    return view('terms-condition');
})->name('terms-condition');

// Public review page — no auth required
Route::get('/{appointmentId}/review', [ReviewController::class, 'show'])->name('review.show');
Route::post('/{appointmentId}/review', [ReviewController::class, 'store'])->name('review.store');
Route::get('/{appointmentId}/invoice', [PatientController::class, 'appointmentInvoice'])->name('patient.appointment-invoice');
