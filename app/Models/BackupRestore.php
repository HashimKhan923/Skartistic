<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A request to put a backup back, its authorisation and its result. */
class BackupRestore extends Model
{
    public const STATUSES = ['waiting' => 'Waiting for approval', 'approved' => 'Authorised', 'running' => 'In progress', 'done' => 'Restored', 'failed' => 'Failed', 'cancelled' => 'Cancelled'];

    protected $fillable = ['backup_id', 'reason', 'requested_by'];

    protected $attributes = ['status' => 'waiting'];

    protected $casts = ['approved_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    public function backup()
    {
        return $this->belongsTo(Backup::class);
    }

    public function safety()
    {
        return $this->belongsTo(Backup::class, 'safety_id');
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function runner()
    {
        return $this->belongsTo(User::class, 'run_by');
    }

    public function dropRequest(): void
    {
        if ($this->status === 'waiting') {
            $this->forceFill(['status' => 'cancelled', 'finished_at' => now()])->save();
        }
    }

    /** An authorisation is for now, not for some day */
    public function isUsable(): bool
    {
        return $this->status === 'approved' && $this->approved_at->gt(now()->subDay());
    }

    public function getNumberAttribute(): string
    {
        return 'RST-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        if ($this->status === 'approved' && ! $this->isUsable()) {
            return ['Authorisation expired', 'badge-yellow'];
        }

        return [self::STATUSES[$this->status], ['done' => 'badge-ok', 'failed' => 'badge-red', 'waiting' => 'badge-warn', 'approved' => 'badge-purple', 'running' => 'badge-purple'][$this->status] ?? 'badge-yellow'];
    }
}
