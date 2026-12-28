<?php

namespace App\Support;

use App\Models\Presence;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** The background jobs: one list for the scheduler and the health page, with a record of every run. */
class Jobs
{
    /** @return array<string, array{0: string, 1: int, 2: callable, 3: int}> name => what it does, minutes between runs, the work, minutes until a stuck run is ignored */
    public static function all(): array
    {
        return [
            'email-queue'    => ['Sends waiting emails, campaigns and reminders to clients', 1, fn () => Mailroom::tick(), 5],
            'notifications'  => ['Finds what needs attention and tells the team', 5, fn () => Notices::tick(), 10],
            'backups'        => ['Makes and checks the planned backups', 10, fn () => Vault::runDue(), 120],
            'cloud-copies'   => ['Copies the newest backups to the connected cloud storage', 30, fn () => Offsite::run(), 120],
            'website-check'  => ['Checks that the website answers', 10, fn () => Health::probe(), 10],
            'business-daily' => ['Creates maintenance invoices, repeating expenses and depreciation', 15, fn () => Finance::catchUp(true), 30],
            'clean-up'       => ['Removes old activity and finished notifications', 1440, function () {
                Presence::where('seen_at', '<', now()->subDays(config('ops.presence.keep_days')))->delete();
                Notices::cleanUp();
                \App\Models\AiChat::where('updated_at', '<', now()->subDays(config('assistant.keep_days')))->delete();
            }, 30],
        ];
    }

    /** Runs one job and writes down how it went. A failure never stops the other jobs. */
    public static function run(string $name): bool
    {
        $start = microtime(true);
        self::note($name, ['started_at' => now()]);
        try {
            (self::all()[$name][2])();
        } catch (\Throwable $e) {
            report($e);
            $error = Str::limit(preg_replace('/\s+/', ' ', $e->getMessage()) ?: class_basename($e), 480);
            self::note($name, ['failed_at' => now(), 'error' => $error, 'ms' => (int) ((microtime(true) - $start) * 1000)]);
            DB::table('job_failures')->insert(['name' => $name, 'error' => $error, 'created_at' => now()]);

            return false;
        }
        self::note($name, ['ok_at' => now(), 'error' => null, 'ms' => (int) ((microtime(true) - $start) * 1000)]);

        return true;
    }

    private static function note(string $name, array $values): void
    {
        DB::table('job_runs')->updateOrInsert(['name' => $name], $values);
    }

    /** Whether the hosting starts the scheduler. The heartbeat is written every minute. */
    public static function alive(): bool
    {
        return ($seen = self::seen()) && $seen > now()->subHour()->timestamp;
    }

    public static function seen(): ?int
    {
        return Cache::get('scheduler-seen');
    }

    /** @return array<int, array<string, mixed>> */
    public static function states(): array
    {
        $runs = DB::table('job_runs')->get()->keyBy('name');
        $time = fn (?string $v) => $v ? \Illuminate\Support\Carbon::parse($v) : null;
        $out = [];
        foreach (self::all() as $name => [$label, $every]) {
            $r = $runs[$name] ?? null;
            [$started, $ok, $failed] = [$time($r?->started_at), $time($r?->ok_at), $time($r?->failed_at)];
            $broken = $failed && (! $ok || $failed->gt($ok));
            $late = $started && $started->lt(now()->subMinutes($every * 3 + 60));
            $out[] = ['name' => $name, 'label' => $label, 'every' => $every, 'started' => $started, 'ok' => $ok, 'failed' => $failed, 'error' => $broken ? $r->error : null, 'ms' => $r?->ms,
                'state' => $broken ? ['Failed', 'badge-red'] : (! $started ? ['Never ran', 'badge-warn'] : ($late ? ['Late', 'badge-warn'] : (! $ok ? ['Running', 'badge-yellow'] : ['Working', 'badge-ok'])))];
        }

        return $out;
    }
}
