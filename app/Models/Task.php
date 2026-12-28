<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\RecordAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use LogsActivity, RecordAccess;

    public const STATUSES = ['todo' => 'To do', 'in_progress' => 'In progress', 'done' => 'Done'];

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'];

    protected $fillable = ['title', 'project_id', 'status', 'priority', 'due_date', 'notes', 'assigned_to'];

    protected $casts = ['due_date' => 'date', 'completed_at' => 'datetime'];

    protected static function booted(): void
    {
        static::saving(function (Task $task) {
            $task->completed_at = $task->status === 'done' ? ($task->completed_at ?? now()) : null;
        });
    }

    public function project()
    {
        return $this->belongsTo(Project::class);
    }

    public function assignee()
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    protected function assignedTo(Builder $query, User $user): void
    {
        $query->where('assigned_to', $user->id)->orWhereHas('project.members', fn ($q) => $q->whereKey($user->id));
    }

    protected function activityAction(string $event): string
    {
        return $event === 'updated' && $this->status === 'done' ? 'completed' : $event;
    }

    public function activityUrl(): string
    {
        return route('admin.work.edit', ['tasks', $this->id], false);
    }
}
