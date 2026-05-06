<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class RegistrationOtpMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $userName,
        public string $code,
    ) {}

    public function envelope(): Envelope
    {
        $name = (string) config('app.name', 'BanglarChaka');

        return new Envelope(
            subject: $name.' — verify your email',
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.registration-otp-text',
        );
    }
}
