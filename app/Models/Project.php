<?php

namespace App\Models;

use App\Models\Concerns\HasFiles;
use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\RecordAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    use HasFiles, LogsActivity, RecordAccess;

    public const STATUSES = ['planned' => 'Planned', 'active' => 'Active', 'on_hold' => 'On hold', 'completed' => 'Completed'];

    protected $fillable = ['name', 'client_id', 'status', 'start_date', 'deadline', 'description', 'contract_value', 'contract_currency'];

    protected $casts = ['start_date' => 'date', 'deadline' => 'date', 'completed_at' => 'datetime', 'contract_value' => 'decimal:2'];

    protected static function booted(): void
    {
        static::deleting(fn ($project) => \App\Support\Finance::guardDelete($project));
        static::saving(function (Project $project) {
            $project->completed_at = $project->status === 'completed' ? ($project->completed_at ?? now()) : null;
        });
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function tasks()
    {
        return $this->hasMany(Task::class);
    }

    public function documents()
    {
        return $this->hasMany(Document::class);
    }

    public function contracts()
    {
        return $this->hasMany(Contract::class);
    }

    public function renewals()
    {
        return $this->hasMany(Renewal::class);
    }

    public function engagements()
    {
        return $this->hasMany(Engagement::class);
    }

    public function bugs()
    {
        return $this->hasMany(Bug::class);
    }

    public function releases()
    {
        return $this->hasMany(Release::class);
    }

    public function members()
    {
        return $this->belongsToMany(User::class);
    }

    protected function assignedTo(Builder $query, User $user): void
    {
        $query->whereHas('members', fn ($q) => $q->whereKey($user->id))->orWhereHas('tasks', fn ($q) => $q->where('assigned_to', $user->id));
    }

    /** Share of tasks done. Needs tasks_count and done_count loaded; null when there are no tasks. */
    public function getProgressAttribute(): ?int
    {
        if ($this->status === 'completed') {
            return 100;
        }

        return $this->tasks_count ? (int) round($this->done_count / $this->tasks_count * 100) : null;
    }

    public function scopeWithProgress($query)
    {
        return $query->withCount(['tasks', 'tasks as done_count' => fn ($q) => $q->where('status', 'done')]);
    }

    public function activityUrl(): string
    {
        return route('admin.work.edit', ['projects', $this->id], false);
    }
}
