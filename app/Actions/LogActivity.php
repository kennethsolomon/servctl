<?php

declare(strict_types=1);

namespace App\Actions;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;

final class LogActivity
{
    /**
     * @param  array<string, mixed>  $properties
     */
    public static function log(string $action, ?Model $subject = null, array $properties = [], ?int $userId = null): ?ActivityLog
    {
        $userId = $userId ?? Auth::id();

        if (! $userId) {
            return null;
        }

        return ActivityLog::create([
            'user_id' => $userId,
            'action' => $action,
            'subject_type' => $subject ? $subject->getMorphClass() : null,
            'subject_id' => $subject?->getKey(),
            'properties' => $properties,
        ]);
    }
}
