<?php

namespace App\Console\Commands;

use App\Exceptions\PaymentException;
use App\Services\AppointmentPaymentService;
use App\Services\FirestoreService;
use App\Support\AppointmentState;
use App\Support\AppointmentTime;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Stripe\StripeClient;

/**
 * One-off correction of appointments saved before the app and the web shared
 * the same payment values (see AppointmentState). Stripe decides whether a
 * booking was paid or refunded; nothing is guessed. No money is moved.
 *
 *   php artisan appointments:sync-payments            # report only
 *   php artisan appointments:sync-payments --apply    # write the changes
 */
class SyncAppointmentPayments extends Command
{
    protected $signature = 'appointments:sync-payments
        {--apply : Write the changes (otherwise only report)}
        {--id=* : Only these appointment ids}';

    protected $description = 'Correct the payment fields of existing appointments against Stripe';

    /** Older field => shared field. */
    private const RENAMED = [
        'stripeTransferId' => 'transferId',
        'payoutReleasedAt' => 'releasedAt',
        'stripeRefundId' => 'refundId',
        'payoutRefundedAt' => 'refundedAt',
    ];

    public function __construct(private FirestoreService $firestore)
    {
        parent::__construct();
    }

    public function handle(): int
    {
        $apply = (bool) $this->option('apply');
        $onlyIds = $this->option('id');
        $now = Carbon::now('UTC');
        $changed = $review = 0;

        $secret = (string) config('services.stripe.secret');
        $stripe = new StripeClient($secret);
        if (! str_starts_with($secret, 'sk_live') && ! str_starts_with($secret, 'rk_live')) {
            $this->warn('This is not a live Stripe key, so live payments cannot be checked here.');
        }

        foreach ($this->firestore->each('appointments') as $id => $appointment) {
            if ($onlyIds && ! in_array($id, $onlyIds, true)) {
                continue;
            }

            [$payment, $problem] = $this->fromStripe($stripe, $id, $appointment);
            ['changes' => $changes, 'review' => $notes] = self::plan($appointment, $payment, $now);
            $notes = array_filter([$problem, ...$notes]);

            $this->line(sprintf('<info>%s</info>  %s / %s', $id,
                AppointmentState::statusLabel(AppointmentState::status($appointment)), AppointmentState::paymentLabel($appointment)));
            foreach ($changes as $field => $value) {
                $this->line(sprintf('    %s: %s -> %s', $field, self::show($appointment[$field] ?? null), self::show($value)));
            }
            foreach ($notes as $note) {
                $this->warn('    CHECK: '.$note);
            }

            $changed += $changes ? 1 : 0;
            $review += $notes ? 1 : 0;
            if ($apply && $changes) {
                $this->firestore->update('appointments', $id, $changes + ['updatedAt' => $now]);
            }
        }

        $this->newLine();
        $this->info(($apply ? 'Corrected: ' : 'To correct: ').$changed.'. To check by hand: '.$review.'.'
            .($apply ? '' : ' Nothing was written; add --apply to write.'));

        return self::SUCCESS;
    }

    /**
     * @return array{0: ?array{id: string, received: int, currency: string, refunded: int}, 1: ?string}
     *                                                                                                 the succeeded payment (or null), and why it couldn't be checked
     */
    private function fromStripe(StripeClient $stripe, string $id, array $appointment): array
    {
        try {
            $paymentId = $appointment['paymentIntentId'] ?? null;
            if (! $paymentId && ! empty($appointment['stripeSessionId'])) {
                $paymentId = $stripe->checkout->sessions->retrieve($appointment['stripeSessionId'])->payment_intent;
            }
            if (! $paymentId) {
                return [null, AppointmentState::isPaid($appointment) ? 'saved as paid, but it has no Stripe payment.' : null];
            }

            $payment = $stripe->paymentIntents->retrieve($paymentId, ['expand' => ['latest_charge']]);
            $owner = $payment->metadata['appointmentId'] ?? null;
            if ($owner && $owner !== $id) {
                return [null, "Stripe payment {$paymentId} belongs to appointment {$owner}."];
            }
            if ($payment->status !== 'succeeded') {
                return [null, AppointmentState::isPaid($appointment) ? "saved as paid, but Stripe says {$payment->status}." : null];
            }

            return [[
                'id' => $payment->id,
                'received' => (int) $payment->amount_received,
                'currency' => $payment->currency,
                'refunded' => (int) ($payment->latest_charge->amount_refunded ?? 0),
            ], null];
        } catch (\Throwable $e) {
            return [null, 'Stripe could not check it: '.$e->getMessage()];
        }
    }

    /**
     * What to write for one appointment.
     *
     * @return array{changes: array, review: list<string>}
     */
    public static function plan(array $appointment, ?array $payment, Carbon $now): array
    {
        $changes = [];
        $review = [];

        if ($payment && $payment['refunded'] >= $payment['received']) {
            $changes += ['paymentStatus' => 'refunded', 'payoutStatus' => 'refunded', 'refundAmount' => $payment['refunded']];
        } elseif ($payment) {
            if ($payment['refunded'] > 0) {
                $review[] = 'partly refunded in Stripe.';
            }
            if (AppointmentState::isRefunded($appointment)) {
                $review[] = 'saved as refunded, but Stripe has no full refund.';
            } else {
                try {
                    $fields = AppointmentPaymentService::paidFields($appointment, $payment['id'], $payment['received'], $payment['currency'], $now) ?? [];
                } catch (PaymentException $e) {
                    $fields = [];
                    $review[] = $e->getMessage();
                }
                // Not the real payment time, and confirming sends the booking
                // emails, which makes no sense for a time that has passed.
                unset($fields['updatedAt'], $fields['paymentCompletedAt']);
                $start = AppointmentTime::startUtc($appointment);
                if (isset($fields['status']) && ! $start?->gt($now)) {
                    unset($fields['status']);
                    $review[] = 'paid but never confirmed, and its time has passed.';
                }
                if (($appointment['payoutStatus'] ?? '') === 'released') {
                    unset($fields['payoutStatus']);
                }
                $changes += $fields;
                if (AppointmentState::isPaid($appointment)) {
                    $changes += ['paymentIntentId' => $payment['id'], 'payoutStatus' => AppointmentState::payout($appointment)];
                }
            }
        } elseif (AppointmentState::isRefunded($appointment)) {
            $changes += ['paymentStatus' => 'refunded', 'payoutStatus' => 'refunded'];
        }

        foreach (self::RENAMED as $old => $new) {
            if (! empty($appointment[$old]) && empty($appointment[$new])) {
                $changes[$new] = str_ends_with($new, 'At') ? AppointmentTime::toUtc($appointment[$old]) : $appointment[$old];
            }
        }
        if (! empty($appointment['rejectedAt']) && empty($appointment['cancelledAt'])) {
            $changes += ['cancelledAt' => AppointmentTime::toUtc($appointment['rejectedAt']), 'cancelledBy' => 'doctor'];
        }

        // Fees saved in dollars become cents, all together with consultationFee.
        if (! ((float) ($appointment['consultationFee'] ?? 0) > 0) && (float) ($appointment['amount'] ?? 0) > 0) {
            $changes['consultationFee'] = AppointmentState::consultationFeeCents($appointment);
            foreach (['transactionFee', 'platformCommission', 'doctorAmount'] as $field) {
                if (isset($appointment[$field])) {
                    $changes[$field] = AppointmentState::feeCents($appointment, $field);
                }
            }
        }

        return [
            'changes' => array_filter($changes, fn ($value, $field) => ($appointment[$field] ?? null) !== $value, ARRAY_FILTER_USE_BOTH),
            'review' => $review,
        ];
    }

    private static function show(mixed $value): string
    {
        return $value === null ? '(none)' : ($value instanceof \DateTimeInterface ? $value->format('Y-m-d H:i') : (string) (is_scalar($value) ? $value : json_encode($value)));
    }
}
