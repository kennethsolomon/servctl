<?php

declare(strict_types=1);

namespace App\Concerns;

use App\Observers\ActivityLogObserver;

/**
 * Add this trait to any model that should automatically log
 * created, updated, and deleted events to the activity log.
 *
 * Models must implement the activityProperties() method to define
 * which attributes are captured in the log entry.
 */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::observe(ActivityLogObserver::class);
    }

    /**
     * Return the properties to log for this model.
     *
     * @return array<string, mixed>
     */
    abstract public function activityProperties(): array;

    /**
     * Return the action prefix for this model (e.g., "server", "mail_domain").
     * Defaults to snake_case of the class name.
     */
    public function activityActionPrefix(): string
    {
        return str(class_basename($this))->snake()->toString();
    }
}
