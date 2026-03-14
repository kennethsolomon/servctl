<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\SourceProvider;
use App\Models\User;

final class SourceProviderPolicy
{
    public function view(User $user, SourceProvider $sourceProvider): bool
    {
        return $user->id === $sourceProvider->user_id;
    }

    public function delete(User $user, SourceProvider $sourceProvider): bool
    {
        return $user->id === $sourceProvider->user_id;
    }
}
