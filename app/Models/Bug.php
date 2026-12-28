<?php

namespace App\Models;

use App\Models\Concerns\HasFiles;
use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\RecordAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** A problem in our own software or a client project. Not a client support ticket. */
class Bug extends Model
{
    use HasFiles, LogsActivity, RecordAccess;

    public const UNRESOLVED = ['open', 'assigned', 'progress', 'testing', 'reopened'];

    protected $fillable = ['title', 'description', 'steps', 'project_id', 'type', 'priority', 'severity', 'reported_on', 'target_date', 'affected_version', 'fixed_version', 'repeat_of', 'release_id'];

    protected $attributes = ['status' => 'open', 'priority' => 'medium', 'severity' => 'medium', 'type' => 'bug', 'reopened' => 0];

    protected $casts = ['reported_on' => 'date', 'target_date' => 'date', 'assigned_at' => 'datetime', 'resolved_at' => 'datetime'];

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function reporter()
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function release()
    {
        return $this->belongsTo(Release::class);
    }

    public function original()
    {
        return $this->belongsTo(self::class, 'repeat_of');
    }

    public function repeats()
    {
        return $this->hasMany(self::class, 'repeat_of')->latest('id');
    }

    public function updates()
    {
        return $this->hasMany(BugUpdate::class)->latest('id');
    }

    protected function assignedTo(Builder $query, User $user): void
    {
        $query->where('assigned_to', $user->id)->orWhere('reporter_id', $user->id)->orWhereIn('project_id', $user->grantedRecords('project'))->orWhereHas('project.members', fn ($q) => $q->whereKey($user->id));
    }

    public function getNumberAttribute(): string
    {
        return 'BUG-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function getIsOpenAttribute(): bool
    {
        return in_array($this->status, self::UNRESOLVED);
    }

    public function getIsLateAttribute(): bool
    {
        return $this->is_open && (bool) $this->target_date?->lt(today());
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        return [config('ops.bug_statuses')[$this->status], ['open' => 'badge-warn', 'assigned' => 'badge-purple', 'progress' => 'badge-purple', 'testing' => 'badge-purple', 'reopened' => 'badge-red', 'resolved' => 'badge-ok'][$this->status] ?? 'badge-yellow'];
    }

    public function activityUrl(): string
    {
        return route('admin.bugs.show', $this->id, false);
    }
}
