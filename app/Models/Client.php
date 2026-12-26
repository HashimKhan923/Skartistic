<?php

namespace App\Models;

use App\Models\Concerns\LogsActivity;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    use LogsActivity;

    protected $fillable = ['name', 'company', 'email', 'phone', 'address', 'notes'];

    public function projects()
    {
        return $this->hasMany(Project::class);
    }

    public function documents()
    {
        return $this->hasMany(Document::class);
    }

    public function activityUrl(): string
    {
        return route('admin.work.edit', ['clients', $this->id], false);
    }
}
