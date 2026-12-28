<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One signed-in browser. Only the dashboard reports here; nothing outside it is seen. */
class Presence extends Model
{
    public $timestamps = false;

    protected $fillable = ['user_id', 'session', 'section', 'browser', 'device', 'ip', 'signed_in_at', 'seen_at', 'active_at', 'ended_at'];

    protected $casts = ['signed_in_at' => 'datetime', 'seen_at' => 'datetime', 'active_at' => 'datetime', 'ended_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function scopeLive(Builder $query): Builder
    {
        return $query->whereNull('ended_at')->where('seen_at', '>', now()->subSeconds(config('ops.presence.offline')));
    }

    public function getStateAttribute(): string
    {
        if ($this->ended_at || $this->seen_at->lt(now()->subSeconds(config('ops.presence.offline')))) {
            return 'offline';
        }

        return $this->active_at?->gte(now()->subSeconds(config('ops.presence.away'))) ? 'online' : 'away';
    }
}
