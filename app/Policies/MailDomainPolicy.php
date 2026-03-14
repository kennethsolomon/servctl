<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\MailDomain;
use App\Models\User;

final class MailDomainPolicy
{
    public function view(User $user, MailDomain $mailDomain): bool
    {
        return $user->id === $mailDomain->user_id;
    }

    public function update(User $user, MailDomain $mailDomain): bool
    {
        return $user->id === $mailDomain->user_id;
    }

    public function delete(User $user, MailDomain $mailDomain): bool
    {
        return $user->id === $mailDomain->user_id;
    }
}
