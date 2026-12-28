<?php

namespace App\Support;

use App\Models\Presence;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/** Keeps track of who has the dashboard open. */
class Presences
{
    public static function key(string $sessionId): string
    {
        return substr(hash('sha256', $sessionId), 0, 16);
    }

    /** Several tabs share one row. The visible one says which section is open and whether the person is active. */
    public static function touch(Request $request, bool $signIn = false, ?string $path = null, bool $active = true): void
    {
        $key = self::key($request->session()->getId());
        $row = Presence::firstOrNew(['session' => $key]);
        [$browser, $device] = self::agent((string) $request->userAgent());
        $row->fill(['user_id' => $request->user()->id, 'browser' => $browser, 'device' => $device, 'ip' => $request->ip(), 'seen_at' => now(), 'ended_at' => null]);
        if ($signIn || ! $row->exists) {
            $row->signed_in_at = now();
        }
        if ($active || ! $row->exists) {
            $row->active_at = now();
            $row->section = $path === null ? $row->section ?? 'Dashboard' : self::section($path);
        }
        try {
            $row->save();
        } catch (\Illuminate\Database\UniqueConstraintViolationException) {
            // Two tabs reported for the first time together; the other one was saved
        }
    }

    public static function end(string $key): void
    {
        Presence::where('session', $key)->whereNull('ended_at')->update(['ended_at' => now()]);
    }

    /** The name of the dashboard section, never the record that is open. */
    private static function section(string $path): string
    {
        try {
            $route = Route::getRoutes()->match(Request::create($path));
            $name = (string) $route->getName();
            if (str_starts_with($name, 'admin.')) {
                return Access::sectionName($name, $route->parameters());
            }
        } catch (\Throwable) {
            // Not a dashboard page
        }

        return 'Dashboard';
    }

    /** @return array{0: string, 1: string} */
    public static function agent(string $agent): array
    {
        $pick = function (array $names) use ($agent) {
            foreach ($names as $find => $name) {
                if (str_contains($agent, $find)) {
                    return $name;
                }
            }

            return null;
        };

        return [
            $pick(['Edg' => 'Edge', 'OPR' => 'Opera', 'SamsungBrowser' => 'Samsung Internet', 'CriOS' => 'Chrome', 'FxiOS' => 'Firefox', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari']) ?? 'Browser',
            $pick(['iPhone' => 'iPhone', 'iPad' => 'iPad', 'Android' => 'Android', 'Windows' => 'Windows', 'Macintosh' => 'Mac', 'CrOS' => 'Chromebook', 'Linux' => 'Linux']) ?? 'Unknown device',
        ];
    }
}
