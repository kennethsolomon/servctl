<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Database;
use App\Models\User;

final class DatabasePolicy
{
    public function view(User $user, Database $database): bool
    {
        return $user->id === $database->user_id;
    }

    public function update(User $user, Database $database): bool
    {
        return $user->id === $database->user_id;
    }

    public function delete(User $user, Database $database): bool
    {
        return $user->id === $database->user_id;
    }
}
