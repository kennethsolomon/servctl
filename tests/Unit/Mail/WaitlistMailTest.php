<?php

declare(strict_types=1);

namespace Tests\Unit\Mail;

use App\Mail\WaitlistConfirmationMail;
use App\Mail\WaitlistInviteMail;
use App\Models\Waitlist;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

final class WaitlistMailTest extends TestCase
{
    use RefreshDatabase;

    public function test_confirmation_mail_has_correct_subject(): void
    {
        $waitlist = Waitlist::factory()->create();
        $mail = new WaitlistConfirmationMail($waitlist);

        $this->assertSame("You're on the list — servctl early access", $mail->envelope()->subject);
    }

    public function test_confirmation_mail_uses_correct_markdown_view(): void
    {
        $waitlist = Waitlist::factory()->create();
        $mail = new WaitlistConfirmationMail($waitlist);

        $this->assertSame('mail.waitlist-confirmation', $mail->content()->markdown);
    }

    public function test_invite_mail_has_correct_subject(): void
    {
        $waitlist = Waitlist::factory()->invited()->create();
        $mail = new WaitlistInviteMail($waitlist, 'https://example.com/join/token');

        $this->assertSame('Your servctl invite is ready', $mail->envelope()->subject);
    }

    public function test_invite_mail_uses_correct_markdown_view(): void
    {
        $waitlist = Waitlist::factory()->invited()->create();
        $mail = new WaitlistInviteMail($waitlist, 'https://example.com/join/token');

        $this->assertSame('mail.waitlist-invite', $mail->content()->markdown);
    }
}
