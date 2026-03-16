<?php

declare(strict_types=1);

namespace App\Actions;

use App\Mail\WaitlistConfirmationMail;
use App\Models\Waitlist;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;

final class JoinWaitlist
{
    public function handle(string $email, ?string $name = null, ?string $referralToken = null): Waitlist
    {
        // Silently succeed for duplicate emails — prevents email enumeration
        $existing = Waitlist::where('email', $email)->first();
        if ($existing !== null) {
            return $existing;
        }

        $referrer = $referralToken
            ? Waitlist::where('referral_token', $referralToken)->first()
            : null;

        $waitlist = DB::transaction(function () use ($email, $name, $referrer): Waitlist {
            $maxPosition = Waitlist::lockForUpdate()->max('position');
            $position = (is_numeric($maxPosition) ? (int) $maxPosition : 0) + 1;

            return Waitlist::create([
                'email' => $email,
                'name' => $name,
                'referral_token' => Str::random(12),
                'referred_by_id' => $referrer?->id,
                'position' => $position,
            ]);
        });

        Mail::to($waitlist->email)->send(new WaitlistConfirmationMail($waitlist));

        return $waitlist;
    }
}
