<?php

declare(strict_types=1);

namespace App\Observers;

use App\Actions\LogActivity;
use App\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/** @phpstan-type LoggableModel Model&LogsActivity */
final class ActivityLogObserver
{
    public function created(Model $model): void
    {
        if (! $this->shouldLog($model)) {
            return;
        }

        assert(method_exists($model, 'activityActionPrefix'));
        assert(method_exists($model, 'activityProperties'));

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

        if ($model->getDirty() === []) {
            return;
        }

        assert(method_exists($model, 'activityActionPrefix'));
        assert(method_exists($model, 'activityProperties'));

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

        assert(method_exists($model, 'activityActionPrefix'));
        assert(method_exists($model, 'activityProperties'));

        LogActivity::log(
            $model->activityActionPrefix().'.deleted',
            $model,
            $model->activityProperties(),
        );
    }

    private function shouldLog(Model $model): bool
    {
        return in_array(LogsActivity::class, class_uses_recursive($model));
    }
}
