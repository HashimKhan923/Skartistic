<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Project extends Model
{
    use LogsActivity;

    public const STATUSES = ['planned' => 'Planned', 'active' => 'Active', 'on_hold' => 'On hold', 'completed' => 'Completed'];

    protected $fillable = ['name', 'client_id', 'status', 'start_date', 'deadline', 'description'];

    protected $casts = ['start_date' => 'date', 'deadline' => 'date', 'completed_at' => 'datetime'];

    protected static function booted(): void
    {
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
