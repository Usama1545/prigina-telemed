<?php

namespace App\Support;

/**
 * Status, payment and payout values of an appointment, and its money, shared
 * with the Flutter app (lib/utils/appointment_state.dart) and the Cloud
 * Functions (functions/appointmentPayment.js). Keep them in step.
 *
 *  - status:        pending_payment | confirmed | completed | cancelled
 *  - paymentStatus: pending | completed | refunded
 *  - payoutStatus:  pending | held | released | refunded
 *
 * Money on an appointment: amount and totalAmount are dollars. consultationFee,
 * transactionFee, platformCommission, doctorAmount, heldAmount and refundAmount
 * are cents. (Old bookings without consultationFee hold the fees in dollars;
 * dollars() handles both.) Everything in doctor_revenue is cents.
 *
 * Screens use these methods rather than the raw fields, so older values
 * (pending, completedPaid, rescheduled, payment_failed) read the same everywhere.
 */
final class AppointmentState
{
    public const PENDING_PAYMENT = 'pending_payment';

    public const CONFIRMED = 'confirmed';

    public const COMPLETED = 'completed';

    public const CANCELLED = 'cancelled';

    public const STATUSES = [self::PENDING_PAYMENT, self::CONFIRMED, self::COMPLETED, self::CANCELLED];

    /** Every stored value that means the same as each status, for queries. */
    public const STORED = [
        self::PENDING_PAYMENT => ['pending_payment', 'pending', 'payment_failed'],
        self::CONFIRMED => ['confirmed', 'rescheduled'],
        self::COMPLETED => ['completed', 'completedPaid'],
        self::CANCELLED => ['cancelled', 'rejected'],
    ];

    private const FEE_FIELDS = ['transactionFee', 'platformCommission', 'doctorAmount'];

    public static function status(array $appointment): string
    {
        $stored = $appointment['status'] ?? '';

        // An older "pending" booking that has been paid for is a real booking.
        if ($stored === 'pending' && self::isPaid($appointment)) {
            return self::CONFIRMED;
        }

        foreach (self::STORED as $status => $values) {
            if (in_array($stored, $values, true)) {
                return $status;
            }
        }

        return self::PENDING_PAYMENT;
    }

    public static function statusLabel(string $status): string
    {
        return match ($status) {
            self::PENDING_PAYMENT => 'Awaiting payment',
            default => ucfirst($status),
        };
    }

    public static function isPaid(array $appointment): bool
    {
        return ($appointment['paymentStatus'] ?? '') === 'completed' && ! self::isRefunded($appointment);
    }

    public static function isRefunded(array $appointment): bool
    {
        return ($appointment['paymentStatus'] ?? '') === 'refunded'
            || ($appointment['payoutStatus'] ?? '') === 'refunded';
    }

    /** Paid | Unpaid | Refunded */
    public static function paymentLabel(array $appointment): string
    {
        return match (true) {
            self::isRefunded($appointment) => 'Refunded',
            self::isPaid($appointment) => 'Paid',
            default => 'Unpaid',
        };
    }

    /** pending (not paid yet) | held | released | refunded */
    public static function payout(array $appointment): string
    {
        return match (true) {
            self::isRefunded($appointment) => 'refunded',
            ($appointment['payoutStatus'] ?? '') === 'released' => 'released',
            self::isPaid($appointment) => 'held',
            default => 'pending',
        };
    }

    /** Pay the doctor: paid, still held, and the consultation is done. */
    public static function canRelease(array $appointment): bool
    {
        return self::payout($appointment) === 'held' && self::status($appointment) === self::COMPLETED;
    }

    /** Refund the patient: paid, still held, and the booking is over. */
    public static function canRefund(array $appointment): bool
    {
        return self::payout($appointment) === 'held'
            && in_array(self::status($appointment), [self::COMPLETED, self::CANCELLED], true);
    }

    public static function consultationFeeCents(array $appointment): int
    {
        $cents = (float) ($appointment['consultationFee'] ?? 0);

        return (int) round($cents > 0 ? $cents : (float) ($appointment['amount'] ?? 0) * 100);
    }

    /** What the patient should have been charged, in cents. */
    public static function expectedCents(array $appointment): int
    {
        $total = (int) round((float) ($appointment['totalAmount'] ?? 0) * 100);

        return $total > 0 ? $total : (int) round(self::consultationFeeCents($appointment) * 1.04);
    }

    /** One of the appointment's fee fields in cents, whichever way it was stored. */
    public static function feeCents(array $appointment, string $field): int
    {
        $value = (float) ($appointment[$field] ?? 0);
        $storedInCents = ! in_array($field, self::FEE_FIELDS, true) || (float) ($appointment['consultationFee'] ?? 0) > 0;

        return (int) round($storedInCents ? $value : $value * 100);
    }

    /**
     * The fields the admin lists show, computed once here for the Blade page
     * and the JSON behind it.
     */
    public static function display(array $appointment): array
    {
        $status = self::status($appointment);

        return [
            'state' => $status,
            'stateLabel' => self::statusLabel($status),
            'paymentLabel' => self::paymentLabel($appointment),
            'payoutState' => self::payout($appointment),
            'canRelease' => self::canRelease($appointment),
            'canRefund' => self::canRefund($appointment),
        ];
    }
}
