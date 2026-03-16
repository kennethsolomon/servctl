<?php

declare(strict_types=1);

namespace App\Actions;

use App\Mail\WaitlistInviteMail;
use App\Models\Waitlist;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

final class InviteFromWaitlist
{
    public function handle(Waitlist $entry): void
    {
        $inviteToken = Str::random(32);

        $entry->invite_token = $inviteToken;
        $entry->invited_at = now();
        $entry->save();

        $signedUrl = URL::temporarySignedRoute(
            'waitlist.join',
            now()->addDays(7),
            ['token' => $inviteToken]
        );

        Mail::to($entry->email)->send(new WaitlistInviteMail($entry, $signedUrl));
    }
}
