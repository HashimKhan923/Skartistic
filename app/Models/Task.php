<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Task extends Model
{
    use LogsActivity;

    public const STATUSES = ['todo' => 'To do', 'in_progress' => 'In progress', 'done' => 'Done'];

    public const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'];

    protected $fillable = ['title', 'project_id', 'status', 'priority', 'due_date', 'notes'];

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

    protected function activityAction(string $event): string
    {
        return $event === 'updated' && $this->status === 'done' ? 'completed' : $event;
    }

    public function activityUrl(): string
    {
        return route('admin.work.edit', ['tasks', $this->id], false);
    }
}
