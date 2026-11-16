<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/** Tells a doctor their registration was declined, why, and to contact the admin team. */
class DoctorRejected extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public array $doctor) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your Doctor Account Was Not Approved – PriGina Global Telemed',
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'emails.doctor-rejected',
        );
    }
}
