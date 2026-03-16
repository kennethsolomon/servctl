<?php

declare(strict_types=1);

namespace App\Mail;

use App\Models\Waitlist;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

final class WaitlistInviteMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public readonly Waitlist $waitlist,
        public readonly string $joinUrl,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Your servctl invite is ready',
        );
    }

    public function content(): Content
    {
        return new Content(
            markdown: 'mail.waitlist-invite',
        );
    }
}
