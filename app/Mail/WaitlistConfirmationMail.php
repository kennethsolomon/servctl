<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Waitlist;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class WaitlistConfirmationMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(public readonly Waitlist $waitlist) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: "You're on the list — servctl early access",
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.waitlist-confirmation',
        );
    }
}
