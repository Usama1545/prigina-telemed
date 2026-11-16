<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Mail\DoctorRejected;
use App\Services\FirestoreService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

/**
 * Doctor account emails sent on request of the Cloud Functions (functions/
 * index.js, onDoctorVerificationChanged), so a rejection made in the app or
 * on the web sends exactly one email. Needs the shared X-Webhook-Secret
 * (CALLS_WEBHOOK_SECRET in both .env files).
 */
class DoctorEmailController extends Controller
{
    public function notifyRejection(Request $request, FirestoreService $firestore, string $doctorId)
    {
        $secret = (string) config('services.calls_webhook.secret');
        if ($secret === '' || ! hash_equals($secret, (string) $request->header('X-Webhook-Secret'))) {
            abort(401);
        }

        $doctor = $firestore->find('doctors', $doctorId);
        if (! $doctor) {
            abort(404);
        }

        // Only while the doctor is still rejected (an admin may have approved them since).
        if (($doctor['isVerified'] ?? false) === true || trim($doctor['rejectionReason'] ?? '') === '') {
            return response()->json(['sent' => false, 'reason' => 'not rejected']);
        }
        if (empty($doctor['email'])) {
            return response()->json(['sent' => false, 'reason' => 'no email']);
        }

        try {
            Mail::to($doctor['email'])->send(new DoctorRejected($doctor));
        } catch (\Throwable $e) {
            Log::error('Doctor rejection email failed for '.$doctorId.': '.$e->getMessage());

            return response()->json(['sent' => false, 'reason' => 'mail error'], 500);
        }

        return response()->json(['sent' => true]);
    }
}
