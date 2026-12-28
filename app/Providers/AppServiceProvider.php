<?php

namespace App\Providers;

use App\Models;
use App\Support\Audit;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Short names in the database instead of class names
        Relation::morphMap([
            'client' => Models\Client::class, 'project' => Models\Project::class, 'task' => Models\Task::class,
            'document' => Models\Document::class, 'user' => Models\User::class, 'role' => Models\Role::class,
        ]);

        // @can('invoice.view') asks the same question as the middleware
        Gate::before(fn (Models\User $user, string $ability) => str_contains($ability, '.') ? $user->allowed($ability) : null);

        foreach (['created', 'updated', 'deleted'] as $event) {
            Event::listen("eloquent.$event: *", fn (string $name, array $data) => Audit::model($event, $data[0]));
        }
    }
}
