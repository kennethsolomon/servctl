<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\ProviderCredential;
use App\Models\User;

final class ProviderCredentialPolicy
{
    public function view(User $user, ProviderCredential $providerCredential): bool
    {
        return $user->id === $providerCredential->user_id;
    }

    public function update(User $user, ProviderCredential $providerCredential): bool
    {
        return $user->id === $providerCredential->user_id;
    }

    public function delete(User $user, ProviderCredential $providerCredential): bool
    {
        return $user->id === $providerCredential->user_id;
    }
}
