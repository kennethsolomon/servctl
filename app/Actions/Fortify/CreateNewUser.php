<?php

declare(strict_types=1);

namespace App\Actions\Fortify;

use App\Concerns\PasswordValidationRules;
use App\Concerns\ProfileValidationRules;
use App\Models\User;
use App\Models\Waitlist;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Validator;
use Laravel\Fortify\Contracts\CreatesNewUsers;

final class CreateNewUser implements CreatesNewUsers
{
    use PasswordValidationRules, ProfileValidationRules;

    /**
     * Validate and create a newly registered user.
     *
     * @param  array<string, string>  $input
     */
    public function create(array $input): User
    {
        Validator::make($input, [
            ...$this->profileRules(),
            'password' => $this->passwordRules(),
        ])->validate();

        $token = Session::get(Waitlist::SESSION_INVITE_KEY);

        abort_unless($token !== null, 403);

        $entry = Waitlist::where('invite_token', $token)
            ->whereNotNull('invited_at')
            ->whereNull('redeemed_at')
            ->first();

        abort_if($entry === null, 403);

        $user = DB::transaction(function () use ($input, $entry): User {
            $user = User::create([
                'name' => $input['name'],
                'email' => $input['email'],
                'password' => $input['password'],
            ]);

            $entry->redeemed_at = now();
            $entry->save();

            return $user;
        });

        Session::forget(Waitlist::SESSION_INVITE_KEY);

        return $user;
    }
}
