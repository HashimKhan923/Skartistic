<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;

/** What is backed up and how often. */
class BackupPlan extends Model
{
    protected $fillable = ['kind', 'name', 'frequency', 'time', 'keep', 'alert_days', 'location', 'active'];

    protected $attributes = ['active' => true];

    protected $casts = ['active' => 'boolean'];

    public function backups()
    {
        return $this->hasMany(Backup::class, 'plan_id')->latest('started_at')->latest('id');
    }

    public function lastGood()
    {
        return $this->hasOne(Backup::class, 'plan_id')->ofMany(['started_at' => 'max', 'id' => 'max'], fn ($q) => $q->where('status', 'success'));
    }

    public function last()
    {
        return $this->hasOne(Backup::class, 'plan_id')->ofMany(['started_at' => 'max', 'id' => 'max']);
    }

    public function isExternal(): bool
    {
        return $this->kind === 'external';
    }

    /** The latest moment this plan should have run, or null when it only runs by hand. */
    public function slot(?Carbon $at = null): ?Carbon
    {
        $at ??= now();
        $on = fn (Carbon $day) => $day->copy()->setTimeFromTimeString($this->time);

        return match ($this->frequency) {
            'daily'   => ($s = $on($at))->gt($at) ? $s->subDay() : $s,
            'weekly'  => ($s = $on($at->copy()->startOfWeek(Carbon::SUNDAY)))->gt($at) ? $s->subWeek() : $s,
            'monthly' => ($s = $on($at->copy()->startOfMonth()))->gt($at) ? $s->subMonthNoOverflow() : $s,
            default   => null,
        };
    }

    public function getNextAttribute(): ?Carbon
    {
        $slot = $this->active && ! $this->isExternal() ? $this->slot() : null;

        return match ($slot ? $this->frequency : null) {
            'daily' => $slot->addDay(), 'weekly' => $slot->addWeek(), 'monthly' => $slot->addMonthNoOverflow(), default => null,
        };
    }

    /** Too long without a successful copy */
    public function getIsStaleAttribute(): bool
    {
        if (! $this->active || ($this->frequency === 'manual' && ! $this->isExternal())) {
            return false;
        }

        return ($this->lastGood?->started_at ?? $this->created_at)->lt(now()->subDays($this->alert_days));
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        return match (true) {
            ! $this->active => ['Off', 'badge-yellow'],
            $this->is_stale => ['No recent backup', 'badge-red'],
            $this->last?->status === 'running' => ['Running', 'badge-purple'],
            $this->last?->status === 'failed' => ['Last one failed', 'badge-red'],
            (bool) $this->lastGood => ['Healthy', 'badge-ok'],
            default => ['No backup yet', 'badge-warn'],
        };
    }
}
