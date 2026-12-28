<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Deployment extends Model
{
    public const OPEN = ['waiting', 'approved', 'running'];

    protected $fillable = ['release_id', 'environment', 'version', 'person_id', 'created_by', 'log'];

    protected $attributes = ['status' => 'waiting'];

    protected $casts = ['approved_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime', 'rolled_back_at' => 'datetime'];

    public function release()
    {
        return $this->belongsTo(Release::class);
    }

    public function person()
    {
        return $this->belongsTo(User::class, 'person_id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function confirmer()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** A request that was turned down or withdrawn */
    public function dropRequest(): void
    {
        if ($this->status === 'waiting') {
            $this->forceFill(['status' => 'cancelled', 'finished_at' => now()])->save();
        }
    }

    public function getNumberAttribute(): string
    {
        return 'DEP-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        return [config('ops.deployment_statuses')[$this->status], ['succeeded' => 'badge-ok', 'failed' => 'badge-red', 'rolled_back' => 'badge-red', 'waiting' => 'badge-warn', 'approved' => 'badge-purple', 'running' => 'badge-purple'][$this->status] ?? 'badge-yellow'];
    }
}
