<?php

namespace App\Models;

use App\Models\Concerns\HasFiles;
use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\RecordAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Work on a client project done by a third party. Its cost is one expense, so payments are never entered twice. */
class Engagement extends Model
{
    use HasFiles, LogsActivity, RecordAccess;

    public const RUNNING = ['active', 'review', 'revision'];

    protected $fillable = ['title', 'project_id', 'vendor_id', 'scope', 'currency', 'agreed_cost', 'start_date', 'deadline', 'pay_by'];

    protected $attributes = ['currency' => 'PKR', 'agreed_cost' => 0, 'progress' => 0, 'status' => 'planned'];

    protected $casts = ['start_date' => 'date', 'deadline' => 'date', 'pay_by' => 'date', 'approved_at' => 'datetime', 'agreed_cost' => 'decimal:2'];

    protected static function booted(): void
    {
        static::deleting(fn ($e) => $e->status !== 'planned' ? throw new \DomainException('Work that was confirmed stays on record. Cancel it instead.') : null);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function vendor()
    {
        return $this->belongsTo(Vendor::class);
    }

    public function expense()
    {
        return $this->hasOne(Expense::class);
    }

    public function deliverables()
    {
        return $this->hasMany(Deliverable::class)->orderByRaw('due_date is null')->orderBy('due_date')->orderBy('id');
    }

    public function updates()
    {
        return $this->hasMany(EngagementUpdate::class)->latest('id');
    }

    public function approver()
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    protected function assignedTo(Builder $query, User $user): void
    {
        $query->whereIn('project_id', $user->grantedRecords('project'))->orWhereHas('project.members', fn ($q) => $q->whereKey($user->id));
    }

    public function getIsLateAttribute(): bool
    {
        return in_array($this->status, self::RUNNING) && (bool) $this->deadline?->lt(today());
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        return [config('work.engagement_statuses')[$this->status], ['active' => 'badge-purple', 'review' => 'badge-warn', 'revision' => 'badge-warn', 'approved' => 'badge-ok', 'cancelled' => 'badge-red'][$this->status] ?? 'badge-yellow'];
    }

    protected function activitySubject(): string
    {
        return 'outsourced work';
    }

    public function activityUrl(): string
    {
        return route('admin.engagements.show', $this->id, false);
    }
}
