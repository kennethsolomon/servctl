<?php

declare(strict_types=1);

namespace App\Observers;

use App\Actions\LogActivity;
use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

final class ActivityLogObserver
{
    public function created(Model $model): void
    {
        if (! $this->shouldLog($model)) {
            return;
        }

        /** @var Model&LogsActivity $model */
        LogActivity::log(
            $model->activityActionPrefix().'.created',
            $model,
            $model->activityProperties(),
        );
    }

    public function updated(Model $model): void
    {
        if (! $this->shouldLog($model)) {
            return;
        }

        // Skip if no meaningful attributes changed
        if ($model->getDirty() === []) {
            return;
        }

        /** @var Model&LogsActivity $model */
        LogActivity::log(
            $model->activityActionPrefix().'.updated',
            $model,
            $model->activityProperties(),
        );
    }

    public function deleted(Model $model): void
    {
        if (! $this->shouldLog($model)) {
            return;
        }

        /** @var Model&LogsActivity $model */
        LogActivity::log(
            $model->activityActionPrefix().'.deleted',
            $model,
            $model->activityProperties(),
        );
    }

    /**
     * @param  Model&LogsActivity  $model
     */
    private function shouldLog(Model $model): bool
    {
        return in_array(LogsActivity::class, class_uses_recursive($model));
    }
}
