<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Approval extends Model
{
    public const STATUSES = ['pending' => 'Waiting', 'approved' => 'Approved', 'rejected' => 'Rejected', 'cancelled' => 'Cancelled', 'failed' => 'Could not be done'];

    protected $fillable = ['action', 'subject_type', 'subject_id', 'label', 'payload', 'reason', 'status', 'requested_by', 'decided_by', 'decided_at', 'outcome'];

    protected $casts = ['payload' => 'array', 'decided_at' => 'datetime'];

    protected static function booted(): void
    {
        // Deployments and restorations hold their own state while they wait
        static::updated(function (Approval $approval): void {
            if (in_array($approval->action, ['deploy', 'restore']) && in_array($approval->status, ['rejected', 'cancelled', 'failed'])) {
                $approval->subject?->dropRequest();
            }
        });
    }

    public function subject()
    {
        return $this->morphTo();
    }

    public function requester()
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    public function decider()
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function comments()
    {
        return $this->hasMany(ApprovalComment::class)->oldest('id');
    }
}
