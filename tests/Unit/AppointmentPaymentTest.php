<?php

namespace Tests\Unit;

use App\Console\Commands\SyncAppointmentPayments as Sync;
use App\Exceptions\PaymentException;
use App\Services\AppointmentPaymentService as Payments;
use App\Support\AppointmentState as State;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

/** The same rules as functions/test/appointmentPayment.test.js and test/appointment_state_test.dart. */
class AppointmentPaymentTest extends TestCase
{
    private function booking(array $extra = []): array
    {
        return $extra + [
            'status' => 'pending_payment', 'paymentStatus' => 'pending', 'payoutStatus' => 'pending',
            'amount' => 50, 'totalAmount' => 52, 'consultationFee' => 5000, 'transactionFee' => 200,
            'paymentIntentId' => 'pi_1',
        ];
    }

    private function paid(string $status, array $extra = []): array
    {
        return $this->booking($extra + ['status' => $status, 'paymentStatus' => 'completed', 'payoutStatus' => 'held']);
    }

    public function test_older_statuses_read_as_the_shared_ones(): void
    {
        foreach ([
            'pending' => 'pending_payment', 'payment_failed' => 'pending_payment', 'pending_payment' => 'pending_payment',
            'rescheduled' => 'confirmed', 'completedPaid' => 'completed', 'rejected' => 'cancelled',
        ] as $stored => $status) {
            $this->assertSame($status, State::status(['status' => $stored]), $stored);
        }
        $this->assertSame('confirmed', State::status(['status' => 'pending', 'paymentStatus' => 'completed']));
        $this->assertSame('pending_payment', State::status([]));
    }

    public function test_payment_label_and_payout(): void
    {
        $this->assertSame(['Unpaid', 'pending'], [State::paymentLabel($this->booking()), State::payout($this->booking(['payoutStatus' => 'held']))]);

        // Web bookings from before payoutStatus was saved: paid means held.
        $web = ['status' => 'completed', 'paymentStatus' => 'completed'];
        $this->assertSame(['Paid', 'held'], [State::paymentLabel($web), State::payout($web)]);

        // A refund made by the older web admin left paymentStatus alone.
        foreach (['pending', 'completed', 'refunded'] as $paymentStatus) {
            $a = $this->paid('cancelled', ['payoutStatus' => 'refunded', 'paymentStatus' => $paymentStatus]);
            $this->assertSame(['Refunded', 'refunded', false], [State::paymentLabel($a), State::payout($a), State::canRefund($a)]);
        }
    }

    public function test_release_and_refund_buttons(): void
    {
        $this->assertSame([true, true], [State::canRelease($this->paid('completed')), State::canRefund($this->paid('completed'))]);
        $this->assertSame([false, true], [State::canRelease($this->paid('cancelled')), State::canRefund($this->paid('cancelled'))]);
        $this->assertSame([false, false], [State::canRelease($this->paid('confirmed')), State::canRefund($this->paid('confirmed'))]);
        $unpaid = $this->booking(['status' => 'completed']);
        $this->assertSame([false, false], [State::canRelease($unpaid), State::canRefund($unpaid)]);
    }

    public function test_fees_are_read_in_cents_however_they_were_stored(): void
    {
        $this->assertSame([5000, 200], [State::consultationFeeCents($this->booking()), State::feeCents($this->booking(), 'transactionFee')]);
        $dollars = ['amount' => 50, 'transactionFee' => 2, 'platformCommission' => 20, 'doctorAmount' => 30];
        $this->assertSame([5000, 200, 2000], [State::consultationFeeCents($dollars), State::feeCents($dollars, 'transactionFee'), State::feeCents($dollars, 'platformCommission')]);
        $this->assertSame(5200, State::expectedCents(['amount' => 50]));
    }

    public function test_paid_fields(): void
    {
        $now = Carbon::now('UTC');
        $pay = fn (array $a, int $cents = 5200) => Payments::paidFields($a, 'pi_1', $cents, 'usd', $now);

        $fields = $pay($this->booking());
        $this->assertSame(['confirmed', 'completed', 'held'], [$fields['status'], $fields['paymentStatus'], $fields['payoutStatus']]);
        $this->assertArrayNotHasKey('status', $pay($this->booking(['status' => 'cancelled'])));
        $this->assertNull($pay($this->paid('confirmed')));
        $this->assertNull($pay($this->booking(['payoutStatus' => 'refunded'])));

        $this->expectException(PaymentException::class);
        $pay($this->booking(), 100);
    }

    public function test_blocked_moves(): void
    {
        $now = Carbon::now('UTC');
        $this->assertNull(Payments::blocked($this->paid('completed'), 'release', $now));
        $this->assertNull(Payments::blocked($this->paid('cancelled'), 'refund', $now));
        $this->assertStringContainsString('only be refunded', Payments::blocked($this->paid('cancelled'), 'release', $now));
        $this->assertStringContainsString('not been paid', Payments::blocked($this->booking(), 'release', $now));
        $this->assertStringContainsString('already been released', Payments::blocked($this->paid('completed', ['payoutStatus' => 'released']), 'refund', $now));

        $claimed = fn (int $ago) => $this->paid('completed', ['payoutClaimedAt' => $now->copy()->subSeconds($ago)]);
        $this->assertStringContainsString('already being processed', Payments::blocked($claimed(5), 'release', $now));
        $this->assertNull(Payments::blocked($claimed(200), 'release', $now));
    }

    public function test_the_fee_agreed_at_booking_wins_then_the_doctors_own(): void
    {
        $settings = ['defaultPlatformFeePercent' => 40];
        $this->assertSame(25.0, Payments::feePercent(['platformFeePercent' => 25], ['platformFeePercent' => 30], $settings));
        $this->assertSame(30.0, Payments::feePercent([], ['platformFeePercent' => 30], $settings));
        $this->assertSame(40.0, Payments::feePercent([], [], $settings));
        $this->assertSame(['platformFee' => 2000, 'doctorAmount' => 3000], Payments::split(5000, 40));
    }

    public function test_correcting_existing_records(): void
    {
        $now = Carbon::parse('2026-12-27', 'UTC');
        $stripe = ['id' => 'pi_1', 'received' => 5200, 'currency' => 'usd', 'refunded' => 0];

        // The app bug: confirmed and charged, but still "pending".
        $app = $this->booking(['status' => 'completed', 'payoutStatus' => 'held']);
        $this->assertSame(['paymentStatus' => 'completed'], Sync::plan($app, $stripe, $now)['changes']);
        // Without Stripe's word nothing is called paid.
        $this->assertSame([], Sync::plan($app, null, $now)['changes']);

        // An older web booking: fees in dollars, no payoutStatus.
        $web = ['status' => 'completed', 'paymentStatus' => 'completed', 'paymentIntentId' => 'pi_1', 'amount' => 50, 'totalAmount' => 52, 'transactionFee' => 2, 'doctorAmount' => 30];
        $this->assertEquals(
            ['payoutStatus' => 'held', 'consultationFee' => 5000, 'transactionFee' => 200, 'doctorAmount' => 3000],
            Sync::plan($web, $stripe, $now)['changes'],
        );

        // Refunded by the older web admin.
        $refunded = $this->booking(['status' => 'cancelled', 'payoutStatus' => 'refunded', 'stripeRefundId' => 're_1']);
        $changes = Sync::plan($refunded, ['refunded' => 5200] + $stripe, $now)['changes'];
        $this->assertSame(['refunded', 're_1', 5200], [$changes['paymentStatus'], $changes['refundId'], $changes['refundAmount']]);

        // Released already: only what is missing.
        $released = $this->paid('completed', ['payoutStatus' => 'released']);
        $this->assertSame([], Sync::plan($released, $stripe, $now)['changes']);

        // Paid but never confirmed: only confirmed if it is still to come.
        $late = $this->booking(['startTimeUTC' => '2026-12-01 10:00:00']);
        $this->assertArrayNotHasKey('status', Sync::plan($late, $stripe, $now)['changes']);
        $this->assertSame('confirmed', Sync::plan(['startTimeUTC' => '2027-01-05 10:00:00'] + $late, $stripe, $now)['changes']['status']);
    }
}
