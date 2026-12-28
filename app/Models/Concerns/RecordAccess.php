<?php

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/** Limits a query to the records one person may see. Each model says what "assigned" means for it. */
trait RecordAccess
{
    public static function bootRecordAccess(): void
    {
        // No return value: Laravel would stop at it and skip the model's own creating steps
        static::creating(function ($model): void {
            $model->created_by ??= auth()->id();
        });
    }

    public function scopeVisibleTo(Builder $query, ?User $user, ?string $section = null): Builder
    {
        $section ??= $this->getTable();
        if (! $user?->allowed("$section.view")) {
            return $query->whereRaw('1 = 0');
        }
        if ($user->scopeOf($section) === 'all') {
            return $query;
        }

        return $query->where(fn ($q) => $q
            ->whereIn($this->qualifyColumn('id'), $user->grantedRecords($this->getMorphClass()))
            ->orWhere($this->qualifyColumn('created_by'), $user->id)
            ->orWhere(fn ($own) => $this->assignedTo($own, $user)));
    }

    public function isVisibleTo(?User $user): bool
    {
        return static::visibleTo($user, $this->accessSection())->whereKey($this->getKey())->exists();
    }

    public function accessSection(): string
    {
        return $this->getTable();
    }

    abstract protected function assignedTo(Builder $query, User $user): void;
}
