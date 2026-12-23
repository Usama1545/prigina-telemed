<?php

namespace Tests\Feature;

use App\Mail\AppointmentConfirmed;
use App\Mail\AppointmentRescheduled;
use App\Mail\AppointmentRescheduledDoctor;
use App\Mail\NewAppointmentBooked;
use App\Mail\NewAppointmentNotification;
use App\Services\FirestoreService;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * POST /api/appointments/{id}/notify-status, as the onAppointmentStatusChanged
 * Cloud Function calls it.
 */
class AppointmentEmailTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $records = [
            'appointments' => ['apt1' => [
                'documentId' => 'apt1',
                'status' => 'confirmed',
                'patientId' => 'pat1',
                'doctorId' => 'doc1',
                'patientName' => 'Ali Raza',
            ]],
            'patients' => ['pat1' => ['email' => 'patient@example.com']],
            'doctors' => ['doc1' => ['email' => 'doctor@example.com']],
        ];

        $firestore = $this->createMock(FirestoreService::class);
        $firestore->method('find')->willReturnCallback(
            fn ($collection, $id) => $records[$collection][$id] ?? null
        );
        $this->app->instance(FirestoreService::class, $firestore);
    }

    public function test_a_paid_booking_emails_the_patient_and_the_doctor(): void
    {
        $this->postJson('/api/appointments/apt1/notify-status?booked=true')
            ->assertOk()
            ->assertJson(['status' => 'booked']);

        Mail::assertSent(NewAppointmentBooked::class, fn ($m) => $m->hasTo('patient@example.com'));
        Mail::assertSent(NewAppointmentNotification::class, fn ($m) => $m->hasTo('doctor@example.com'));
        Mail::assertNotSent(AppointmentConfirmed::class);
    }

    public function test_a_reschedule_emails_the_patient_and_the_doctor(): void
    {
        $this->postJson('/api/appointments/apt1/notify-status?reschedule=true')
            ->assertOk()
            ->assertJson(['status' => 'rescheduled']);

        Mail::assertSent(AppointmentRescheduled::class, fn ($m) => $m->hasTo('patient@example.com'));
        Mail::assertSent(AppointmentRescheduledDoctor::class, fn ($m) => $m->hasTo('doctor@example.com'));
    }

    public function test_a_plain_status_change_still_emails_the_patient_only(): void
    {
        $this->postJson('/api/appointments/apt1/notify-status?reschedule=false')
            ->assertOk()
            ->assertJson(['status' => 'confirmed']);

        Mail::assertSent(AppointmentConfirmed::class, fn ($m) => $m->hasTo('patient@example.com'));
        Mail::assertNotSent(NewAppointmentNotification::class);
    }
}
