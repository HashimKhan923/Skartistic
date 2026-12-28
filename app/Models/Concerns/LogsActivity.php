<?php

namespace App\Models\Concerns;

use App\Models\Activity;

/** Feeds the dashboard's activity list. */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(fn ($model) => $model->logActivity('created'));
        static::updated(function ($model) {
            // Opening a message marks it read; that is not news
            if (array_diff(array_keys($model->getChanges()), ['is_read', 'updated_at'])) {
                $model->logActivity('updated');
            }
        });
        static::deleted(fn ($model) => $model->logActivity('deleted'));
    }

    private function logActivity(string $event): void
    {
        if ($this->getAttribute('is_spam')) {
            return;
        }
        try {
            Activity::log($this->activitySubject(), $this->activityAction($event), $this->activityTitle(), $event === 'deleted' ? null : $this->activityUrl());
        } catch (\Throwable $e) {
            report($e); // a missing log line must never block the save itself
        }
    }

    protected function activitySubject(): string
    {
        return strtolower(class_basename($this));
    }

    protected function activityAction(string $event): string
    {
        return $event;
    }

    protected function activityTitle(): string
    {
        return (string) ($this->name ?? $this->title);
    }

    abstract public function activityUrl(): string;
}
