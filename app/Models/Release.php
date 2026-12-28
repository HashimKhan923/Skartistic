<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\RecordAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** One version of a project's software. It counts as released only after a confirmed production deployment. */
class Release extends Model
{
    use LogsActivity, RecordAccess;

    /** Still on the way to production */
    public const PENDING = ['development', 'ready_testing', 'testing', 'passed', 'ready', 'deploying', 'failed'];

    protected $fillable = ['project_id', 'version', 'name', 'description', 'type', 'developer_id', 'target_date', 'notes'];

    protected $attributes = ['status' => 'development', 'type' => 'minor'];

    protected $casts = ['target_date' => 'date', 'released_at' => 'datetime', 'notes' => 'array'];

    protected static function booted(): void
    {
        static::deleting(fn ($r) => $r->deployments()->exists() ? throw new \DomainException('This release has a deployment history, so it stays on record.') : null);
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function developer()
    {
        return $this->belongsTo(User::class, 'developer_id');
    }

    public function bugs()
    {
        return $this->hasMany(Bug::class)->latest('id');
    }

    public function tasks()
    {
        return $this->belongsToMany(Task::class);
    }

    public function deployments()
    {
        return $this->hasMany(Deployment::class)->latest('id');
    }

    protected function assignedTo(Builder $query, User $user): void
    {
        $query->where('developer_id', $user->id)->orWhereIn('project_id', $user->grantedRecords('project'))->orWhereHas('project.members', fn ($q) => $q->whereKey($user->id));
    }

    public function getNumberAttribute(): string
    {
        return 'REL-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function getIsLateAttribute(): bool
    {
        return in_array($this->status, self::PENDING) && (bool) $this->target_date?->lt(today());
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        return [config('ops.release_statuses')[$this->status], ['released' => 'badge-ok', 'failed' => 'badge-red', 'rolled_back' => 'badge-red', 'ready' => 'badge-warn', 'deploying' => 'badge-warn', 'development' => 'badge-yellow'][$this->status] ?? 'badge-purple'];
    }

    protected function activityTitle(): string
    {
        return trim($this->version.' '.$this->name);
    }

    public function activityUrl(): string
    {
        return route('admin.releases.show', $this->id, false);
    }
}
