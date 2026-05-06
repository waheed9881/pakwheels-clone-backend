<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class InterviewInvitationMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(
        public string $candidateName,
        public string $registerUrl,
        public ?string $scheduledAt = null,
    ) {}

    public function envelope(): Envelope
    {
        $name = (string) config('app.name', 'BanglarChaka');

        return new Envelope(
            subject: $name.' — complete your registration',
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'emails.interview-invitation-text',
        );
    }
}
