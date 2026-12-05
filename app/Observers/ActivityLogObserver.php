<?php

namespace App\Observers;

use App\Support\ActivityLogger;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class ActivityLogObserver
{
    public function created(Model $model): void
    {
        if (! auth()->check()) {
            return;
        }

        ActivityLogger::log($this->prefix($model).'.created', $model);
    }

    public function updated(Model $model): void
    {
        if (! auth()->check()) {
            return;
        }

        $changed = array_keys($model->getChanges());
        $changed = array_values(array_diff($changed, ['updated_at', 'password', 'remember_token']));

        if ($changed === []) {
            return;
        }

        ActivityLogger::log($this->prefix($model).'.updated', $model, ['fields' => $changed]);
    }

    public function deleted(Model $model): void
    {
        if (! auth()->check()) {
            return;
        }

        ActivityLogger::log($this->prefix($model).'.deleted', $model);
    }

    private function prefix(Model $model): string
    {
        return Str::snake(class_basename($model));
    }
}
