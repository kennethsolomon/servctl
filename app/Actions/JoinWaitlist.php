<?php

declare(strict_types=1);

namespace App\Actions;

use App\Mail\WaitlistConfirmationMail;
use App\Models\Waitlist;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class JoinWaitlist
{
    public function handle(string $email, ?string $name = null, ?string $referralToken = null): Waitlist
    {
        $referrer = $referralToken
            ? Waitlist::where('referral_token', $referralToken)->first()
            : null;

        $waitlist = Waitlist::create([
            'email' => $email,
            'name' => $name,
            'referral_token' => Str::random(12),
            'referred_by_id' => $referrer?->id,
            'position' => Waitlist::count() + 1,
        ]);

        Mail::to($waitlist->email)->send(new WaitlistConfirmationMail($waitlist));

        return $waitlist;
    }
}
