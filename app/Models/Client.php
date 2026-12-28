<?php

namespace App\Models;

use App\Models\Concerns\HasFiles;
use App\Models\Concerns\LogsActivity;
use App\Models\Concerns\RecordAccess;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Client extends Model
{
    use HasFiles, LogsActivity, RecordAccess;

    public const SENSITIVE = ['email', 'phone', 'address', 'notes'];

    protected $fillable = ['name', 'company', 'email', 'phone', 'address', 'notes'];

    protected static function booted(): void
    {
        static::deleting(fn ($client) => \App\Support\Finance::guardDelete($client));
    }

    public function projects()
    {
        return $this->hasMany(Project::class);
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

    /** The client an entry most likely repeats: same email, or same name and company. */
    public static function duplicateOf(array $data, ?int $except = null): ?self
    {
        return static::query()->when($except, fn ($q) => $q->whereKeyNot($except))->where(function ($q) use ($data) {
            $q->where(fn ($same) => $same->where('name', $data['name'] ?? '')->where(fn ($c) => empty($data['company']) ? $c->whereNull('company')->orWhere('company', '') : $c->where('company', $data['company'])));
            if (! empty($data['email'])) {
                $q->orWhere('email', $data['email']);
            }
        })->first();
    }

    protected function assignedTo(Builder $query, User $user): void
    {
        $query->whereHas('projects.members', fn ($q) => $q->whereKey($user->id));
    }

    public function activityUrl(): string
    {
        return route('admin.work.edit', ['clients', $this->id], false);
    }
}
