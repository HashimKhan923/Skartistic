<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class Access
{
    /**
     * The abilities a request needs. An empty list means any signed-in team member;
     * null means the route is not in config/access.php, so only the Super Admin may use it.
     *
     * @return array<int, string>|null
     */
    public static function needed(Request $request): ?array
    {
        $route = $request->route();
        $needed = self::forRoute((string) $route->getName(), $route->parameters(), $request->method());
        if ($needed && $request->allFiles()) {
            $section = Str::before($needed[0], '.');
            // In the Knowledge Base each folder decides who may upload
            if ($section !== 'knowledge' && in_array('upload', config("access.sections.$section.actions"))) {
                $needed[] = "$section.upload";
            }
        }

        return $needed;
    }

    /** Whether to show a link: true when this person could open it. */
    public static function opens(User $user, string $name, mixed $params = []): bool
    {
        $params = is_array($params) ? $params : [Str::startsWith($name, 'admin.work.') ? 'module' : 'type' => $params];
        $needed = $user->isSuper() ? [] : self::forRoute($name, $params, 'GET');

        return $needed !== null && ! array_filter($needed, fn ($ability) => ! $user->allowed($ability));
    }

    /** What the live activity page calls a page. It names the section, not the record. */
    public static function sectionName(string $route, array $params = []): string
    {
        $needed = self::forRoute($route, $params, 'GET');
        $section = $needed ? Str::before($needed[0], '.') : null;

        return config("access.sections.$section.label") ?? match (true) {
            str_contains($route, 'profile') || str_contains($route, 'password') => 'My profile',
            str_contains($route, 'approvals')                                   => 'Approvals',
            default                                                             => 'Dashboard',
        };
    }

    private static function forRoute(string $name, array $params, string $method): ?array
    {
        $name = Str::after($name, 'admin.');
        if (Str::is(config('access.open'), $name)) {
            return [];
        }

        $record = false;
        if (Str::startsWith($name, 'work.')) {
            [$section, $record] = [$params['module'] ?? '', true];
        } elseif (Str::startsWith($name, 'documents.') && isset($params['type'])) {
            [$section, $record] = [$params['type'], true];
        } else {
            $section = null;
            foreach (config('access.routes') as $pattern => $target) {
                if (Str::is($pattern, $name)) {
                    $section = $target;
                    break;
                }
            }
        }
        if (! $section) {
            return null;
        }
        if (str_contains($section, '.')) {
            return [$section];
        }
        if (! config("access.sections.$section")) {
            return null;
        }

        $last = Str::afterLast($name, '.');
        $action = match (true) {
            $last === 'exported'                                        => 'export',
            in_array($last, ['create', 'store', 'duplicate'])           => 'create',
            in_array($method, ['GET', 'HEAD'])                          => $last === 'edit' && ! $record ? 'edit' : 'view',
            $method === 'DELETE'                                        => 'delete',
            default                                                     => 'edit',
        };

        return ["$section.$action"];
    }

    /** @return array<int, string> every ability that exists */
    public static function all(): array
    {
        return collect(config('access.sections'))->flatMap(fn ($s, $key) => array_map(fn ($a) => "$key.$a", $s['actions']))->values()->all();
    }

    /** Signs a person out everywhere, except in the session given. */
    public static function endSessions(User $user, ?string $except = null): int
    {
        // A new token also ends "keep me signed in" on every device
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();
        if (config('session.driver') !== 'database') {
            return 0;
        }

        \App\Models\Presence::where('user_id', $user->id)->whereNull('ended_at')->when($except, fn ($q) => $q->where('session', '!=', Presences::key($except)))->update(['ended_at' => now()]);

        return DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->when($except, fn ($q) => $q->where('id', '!=', $except))->delete();
    }

    /** Signs one browser out. "Keep me signed in" ends everywhere, or that browser would come straight back. */
    public static function endSession(User $user, string $key): bool
    {
        $id = DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->pluck('id')->first(fn ($id) => Presences::key($id) === $key);
        Presences::end($key);
        $user->forceFill(['remember_token' => Str::random(60)])->saveQuietly();

        return $id !== null && DB::table(config('session.table', 'sessions'))->where('id', $id)->delete() > 0;
    }

    /** People who can be given work. */
    public static function team()
    {
        return User::where('status', 'active')->whereNotNull('role_id')->orderBy('name')->get(['id', 'name', 'designation', 'avatar']);
    }
}
