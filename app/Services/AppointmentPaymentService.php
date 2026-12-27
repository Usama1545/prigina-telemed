<?php

namespace App\Services;

use App\Exceptions\PaymentException;
use App\Support\AppointmentState;
use App\Support\AppointmentTime;
use Carbon\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\ApiErrorException;
use Stripe\StripeClient;

/**
 * Recording an appointment's payment, releasing it to the doctor, or refunding
 * it to the patient. Used by the booking page, the admin payment buttons
 * (AdminPaymentController) and missed-appointment decisions
 * (AdminMissedAppointmentController).
 *
 * The app does the same through functions/appointmentPayment.js: the same
 * checks and the same fields. Keep them in step.
 *
 * release() and refund() return null on success, or the error message.
 */
class AppointmentPaymentService
{
    /** A payout claim left behind by a crashed release/refund expires after this. */
    private const CLAIM_SECONDS = 120;

    /** Statuses a successful payment confirms. */
    private const AWAITING_PAYMENT = AppointmentState::STORED[AppointmentState::PENDING_PAYMENT];

    public function __construct(protected FirestoreService $firestore) {}

    /**
     * The fields a successful payment writes, or null if it is already
     * recorded. A payment for a cancelled booking is recorded without reviving
     * it, so that an admin can refund it.
     *
     * @throws PaymentException if the payment doesn't cover the price
     */
    public static function paidFields(array $appointment, string $paymentIntentId, int $receivedCents, string $currency, Carbon $now): ?array
    {
        if (AppointmentState::isPaid($appointment) || AppointmentState::isRefunded($appointment)) {
            return null;
        }

        // One cent of slack: the app and the web round the 4% fee separately.
        $expected = AppointmentState::expectedCents($appointment);
        if ($currency !== 'usd' || $expected <= 0 || $receivedCents < $expected - 1) {
            throw new PaymentException("Payment {$paymentIntentId} ({$receivedCents} {$currency}) does not cover {$expected} usd cents.");
        }

        $confirms = in_array($appointment['status'] ?? 'pending', self::AWAITING_PAYMENT, true);

        return [
            ...($confirms ? ['status' => AppointmentState::CONFIRMED] : []),
            'paymentStatus' => 'completed',
            'payoutStatus' => 'held',
            'paymentIntentId' => $paymentIntentId,
            'paymentCompletedAt' => $now,
            'updatedAt' => $now,
        ];
    }

    /**
     * Records a succeeded payment once; the stripeWebhook Cloud Function may
     * have done it already. $extra is saved along with it.
     *
     * @throws PaymentException
     */
    public function markPaid(string $appointmentId, string $paymentIntentId, int $receivedCents, string $currency, array $extra = []): void
    {
        $this->firestore->transaction(function ($t, $db) use ($appointmentId, $paymentIntentId, $receivedCents, $currency, $extra) {
            $ref = $db->collection('appointments')->document($appointmentId);
            $snapshot = $t->snapshot($ref);
            if (! $snapshot->exists()) {
                throw new PaymentException('Appointment not found.');
            }

            $fields = self::paidFields($snapshot->data(), $paymentIntentId, $receivedCents, $currency, Carbon::now('UTC'));
            if ($fields || $extra) {
                $t->set($ref, ($fields ?? []) + $extra, ['merge' => true]);
            }
        });
        $this->forgetCaches();
    }

    /** Whether the appointment is paid, asking Stripe (and recording it) if Firestore doesn't say so. */
    public function isPaid(string $appointmentId, array $appointment): bool
    {
        if (AppointmentState::isPaid($appointment)) {
            return true;
        }
        $paymentIntentId = $appointment['paymentIntentId'] ?? null;
        if (AppointmentState::isRefunded($appointment) || ! $paymentIntentId) {
            return false;
        }

        $payment = $this->stripe()->paymentIntents->retrieve($paymentIntentId);
        $owner = $payment->metadata['appointmentId'] ?? null;
        if ($payment->status !== 'succeeded' || ($owner && $owner !== $appointmentId)) {
            return false;
        }
        $this->markPaid($appointmentId, $payment->id, (int) $payment->amount_received, $payment->currency);

        return true;
    }

    public function release(string $appointmentId, array $appointment): ?string
    {
        return $this->withClaim($appointmentId, $appointment, 'release', function (array $appointment) use ($appointmentId) {
            $doctorId = $appointment['doctorId'] ?? null;
            $doctor = $doctorId ? $this->firestore->find('doctors', $doctorId) : null;
            if (! $doctor) {
                throw new PaymentException('Doctor not found.');
            }

            $payoutsEnabled = $doctor['payoutsEnabled'] ?? $doctor['stripeOnboardingComplete'] ?? false;
            if (empty($doctor['stripeAccountId']) || ! $payoutsEnabled) {
                throw new PaymentException('Doctor has not completed Stripe payout setup.');
            }

            $percent = self::feePercent($appointment, $doctor, $this->firestore->find('app_settings', 'payment') ?? []);
            $fee = AppointmentState::consultationFeeCents($appointment);
            ['platformFee' => $platformFee, 'doctorAmount' => $doctorAmount] = self::split($fee, $percent);
            if ($doctorAmount <= 0) {
                throw new PaymentException("The doctor's share is \$0, so there is nothing to release.");
            }

            // A transfer made by an attempt that failed before saving is reused.
            $stripe = $this->stripe();
            $transfer = null;
            foreach ($stripe->transfers->all(['transfer_group' => $appointmentId, 'limit' => 10])->data as $earlier) {
                if (! $earlier->reversed) {
                    $transfer = $earlier;
                    $doctorAmount = (int) $earlier->amount;
                    $platformFee = $fee - $doctorAmount;
                    break;
                }
            }
            $transfer ??= $stripe->transfers->create([
                'amount' => $doctorAmount,
                'currency' => 'usd',
                'destination' => $doctor['stripeAccountId'],
                'transfer_group' => $appointmentId,
                'description' => 'Payout for appointment '.$appointmentId,
                'metadata' => ['appointmentId' => $appointmentId],
            ]);

            $now = Carbon::now('UTC');
            $transactionFee = AppointmentState::feeCents($appointment, 'transactionFee');

            $this->firestore->transaction(function ($t, $db) use ($appointmentId, $doctorId, $transfer, $percent, $fee, $transactionFee, $platformFee, $doctorAmount, $now) {
                $t->set($db->collection('appointments')->document($appointmentId), [
                    'payoutStatus' => 'released',
                    'transferId' => $transfer->id,
                    'releasedAt' => $now,
                    'platformFeePercent' => $percent,
                    'consultationFee' => $fee,
                    'transactionFee' => $transactionFee,
                    'platformCommission' => $platformFee,
                    'doctorAmount' => $doctorAmount,
                    'payoutClaimedAt' => null,
                    'updatedAt' => $now,
                    'updatedBy' => session('admin_uid'),
                ], ['merge' => true]);
                $t->set($db->collection('doctor_revenue')->document($appointmentId), [
                    'doctorId' => $doctorId,
                    'appointmentId' => $appointmentId,
                    'amount' => $fee,
                    'platformFee' => $platformFee,
                    'netAmount' => $doctorAmount,
                    'transactionFee' => $transactionFee,
                    'platformFeePercent' => $percent,
                    'transferId' => $transfer->id,
                    'status' => 'paid',
                    'releasedAt' => $now,
                    'createdAt' => $now,
                ]);
            });
        });
    }

    public function refund(string $appointmentId, array $appointment): ?string
    {
        return $this->withClaim($appointmentId, $appointment, 'refund', function (array $appointment) use ($appointmentId) {
            $paymentIntentId = $appointment['paymentIntentId'] ?? null;
            if (! $paymentIntentId) {
                throw new PaymentException('No Stripe payment was found for this appointment.');
            }

            $stripe = $this->stripe();
            try {
                $refund = $stripe->refunds->create(['payment_intent' => $paymentIntentId]);
            } catch (ApiErrorException $e) {
                // Refunded earlier (e.g. in the Stripe dashboard): just record it.
                $refund = $e->getStripeCode() === 'charge_already_refunded'
                    ? ($stripe->refunds->all(['payment_intent' => $paymentIntentId, 'limit' => 1])->data[0] ?? null)
                    : null;
                if (! $refund) {
                    throw $e;
                }
            }

            $now = Carbon::now('UTC');
            $this->firestore->update('appointments', $appointmentId, [
                'paymentStatus' => 'refunded',
                'payoutStatus' => 'refunded',
                'refundId' => $refund->id,
                'refundAmount' => (int) $refund->amount,
                'refundedAt' => $now,
                'payoutClaimedAt' => null,
                'updatedAt' => $now,
                'updatedBy' => session('admin_uid'),
            ]);
        });
    }

    /** The fee agreed at booking, else the doctor's own, else the platform default. */
    public static function feePercent(array $appointment, array $doctor, array $settings): float
    {
        foreach ([$appointment['platformFeePercent'] ?? null, $doctor['platformFeePercent'] ?? null, $settings['defaultPlatformFeePercent'] ?? null] as $percent) {
            if (is_numeric($percent) && $percent >= 0 && $percent <= 100) {
                return (float) $percent;
            }
        }

        return 40.0;
    }

    /** @return array{platformFee: int, doctorAmount: int} cents */
    public static function split(int $feeCents, float $percent): array
    {
        $platformFee = (int) round($feeCents * $percent / 100);

        return ['platformFee' => $platformFee, 'doctorAmount' => $feeCents - $platformFee];
    }

    /**
     * Why the held payment can't be released/refunded, or null if it can.
     */
    public static function blocked(array $appointment, string $action, Carbon $now): ?string
    {
        $payout = $appointment['payoutStatus'] ?? '';
        if (in_array($payout, ['released', 'refunded'], true)) {
            return 'This payment has already been '.$payout.'.';
        }
        if (! AppointmentState::isPaid($appointment)) {
            return 'This appointment has not been paid.';
        }
        if ($action === 'release' && AppointmentState::status($appointment) === AppointmentState::CANCELLED) {
            return 'This appointment was cancelled, so its payment can only be refunded.';
        }
        $claimedAt = AppointmentTime::toUtc($appointment['payoutClaimedAt'] ?? null);
        if ($claimedAt && $claimedAt->gt($now->copy()->subSeconds(self::CLAIM_SECONDS))) {
            return 'This payment is already being processed. Please try again in a few minutes.';
        }

        return null;
    }

    /**
     * Claims the held payment, so a double click, or the app and the web at
     * once, can't release or refund it twice; then runs $move with the fresh
     * appointment.
     */
    private function withClaim(string $appointmentId, array $appointment, string $action, callable $move): ?string
    {
        $claimed = false;

        try {
            $payout = $appointment['payoutStatus'] ?? '';
            if (! in_array($payout, ['released', 'refunded'], true)) {
                $this->isPaid($appointmentId, $appointment); // records it if only Stripe knows
            }

            $fresh = $this->firestore->transaction(function ($t, $db) use ($appointmentId, $action) {
                $ref = $db->collection('appointments')->document($appointmentId);
                $snapshot = $t->snapshot($ref);
                $current = $snapshot->exists() ? $snapshot->data() : [];
                $now = Carbon::now('UTC');
                if ($error = self::blocked($current, $action, $now)) {
                    throw new PaymentException($error);
                }
                $t->set($ref, ['payoutClaimedAt' => $now], ['merge' => true]);

                return $current;
            });
            $claimed = true;

            $move($fresh);
            $this->forgetCaches();
            Log::info("Appointment {$appointmentId}: {$action} done.");

            return null;
        } catch (\Throwable $e) {
            Log::error("Appointment {$appointmentId}: {$action} failed: ".$e->getMessage());
            if ($claimed) {
                try {
                    $this->firestore->update('appointments', $appointmentId, ['payoutClaimedAt' => null]);
                } catch (\Throwable) {
                    // It expires by itself.
                }
            }

            return match (true) {
                $e instanceof PaymentException => $e->getMessage(),
                $e instanceof ApiErrorException => 'Stripe error: '.$e->getMessage(),
                default => 'Something went wrong. Please check the payment in Stripe before trying again.',
            };
        }
    }

    protected function stripe(): StripeClient
    {
        return new StripeClient(config('services.stripe.secret'));
    }

    private function forgetCaches(): void
    {
        foreach (['admin:stats', 'admin:appointment-stats', 'admin:dashboard-charts'] as $key) {
            Cache::forget($key);
        }
        ReportService::clearCaches();
    }
}
