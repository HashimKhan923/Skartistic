<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Which event, under which conditions, tells whom, how and when. */
class NotifyRule extends Model
{
    protected $fillable = ['name', 'type', 'active', 'audience', 'audience_ids', 'days', 'urgent', 'min_amount', 'channels', 'timing', 'repeat_days', 'repeat_max', 'up_hours', 'up_audience', 'up_ids'];

    protected $attributes = ['active' => true, 'audience' => 'all', 'urgent' => false, 'channels' => '["bell"]', 'timing' => 'day', 'repeat_max' => 3];

    protected $casts = ['builtin' => 'boolean', 'active' => 'boolean', 'urgent' => 'boolean', 'audience_ids' => 'array', 'days' => 'array', 'channels' => 'array', 'up_ids' => 'array', 'min_amount' => 'decimal:2', 'since' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(function (self $r) {
            // Starts counting anew when it is switched on or speaks through a new channel
            if (! $r->exists || $r->isDirty(['channels', 'repeat_days']) || ($r->isDirty('active') && $r->active)) {
                $r->since = now();
            }
        });
    }

    /** @return array<string, mixed> */
    public function getMetaAttribute(): array
    {
        return config('notify.types')[$this->type] ?? [$this->type, 'system', 'bell'];
    }

    public function aims(User $user): bool
    {
        return self::hits($user, $this->audience, $this->audience_ids);
    }

    public function aimsUp(User $user): bool
    {
        return $this->up_hours && $this->up_audience && self::hits($user, $this->up_audience, $this->up_ids);
    }

    private static function hits(User $user, string $audience, ?array $ids): bool
    {
        return match ($audience) {
            'roles' => in_array($user->role_id, array_map('intval', $ids ?? []), true),
            'people' => in_array($user->id, array_map('intval', $ids ?? []), true),
            default => true,
        };
    }

    /** The conditions for one event, apart from who it is for. Returns the step for dates, '' without one, null when it does not fit. */
    public function step(array $item): ?string
    {
        if (($this->urgent && $item['tone'] !== 'bad') || ($this->min_amount !== null && (float) ($item['amount'] ?? 0) < (float) $this->min_amount)) {
            return null;
        }
        if (! isset($item['left'])) {
            return '';
        }
        $hit = array_filter(array_map('intval', $this->days ?? $this->meta['days'] ?? []), fn ($d) => $d >= $item['left']);

        return $hit ? '-d'.min($hit) : null;
    }
}
