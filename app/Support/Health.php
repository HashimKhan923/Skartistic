<?php

namespace App\Support;

use App\Models\BackupPlan;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Models\Integration;
use App\Models\NoticeSend;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;

/** Measures the parts this system depends on. Nothing here is a guess: a part that was not measured says so. */
class Health
{
    /** @return array<int, array{label: string, ok: ?bool, note: string}> ok null = not measured yet */
    public static function checks(): array
    {
        $checks = [];
        $add = function (string $label, ?bool $ok, string $note) use (&$checks) {
            $checks[] = ['label' => $label, 'ok' => $ok, 'note' => $note];
        };
        $start = microtime(true);
        try {
            DB::select('select 1');
            $add('Database', true, round((microtime(true) - $start) * 1000, 1).' ms');
        } catch (\Throwable) {
            $add('Database', false, 'Not reachable');
        }
        $site = self::site();
        // An old answer says nothing about now
        $old = $site && $site['at'] < now()->subHour()->timestamp;
        $add('Website', $site && ! $old ? $site['ok'] : null, ! $site ? 'Not checked yet' : ($old ? 'Last checked '.Carbon::createFromTimestamp($site['at'], config('app.timezone'))->format('j M, H:i') : ($site['ok'] ? 'Answers in '.$site['ms'].' ms' : $site['note'])));
        if ($until = $site['cert'] ?? null) {
            $add('Security certificate', $until > now()->addDays(14)->timestamp, 'Valid until '.Carbon::createFromTimestamp($until, config('app.timezone'))->format('j M Y'));
        }
        $ok = is_writable(Storage::disk('public')->path(''));
        $add('File storage', $ok, $ok ? 'Writable' : 'Read only: uploads will fail');
        $ok = is_dir(public_path('storage'));
        $add('Image links', $ok, $ok ? 'Working' : 'Missing storage link');
        if (function_exists('disk_free_space') && ($free = @disk_free_space(base_path())) && ($total = @disk_total_space(base_path()))) {
            $add('Disk space', $free / $total > 0.05, round($free / 1073741824).' GB free on the server');
        }
        $box = EmailAccount::main();
        $add('Email', $box ? $box->badge[0] !== 'Not working' : false, ! $box ? 'No mailbox connected' : $box->email.': '.strtolower($box->badge[0]));
        $seen = Jobs::seen();
        $add('Scheduled jobs', Jobs::alive(), Jobs::alive() ? 'Last ran '.Carbon::createFromTimestamp($seen, config('app.timezone'))->format('H:i') : ($seen ? 'Stopped: check the cron job' : 'Not running: add the cron job'));
        $problems = Vault::problems();
        $none = BackupPlan::where('active', true)->with('lastGood')->get()->filter(fn ($p) => ! $p->lastGood);
        $add('Backups', $problems ? false : ($none->isEmpty() ? true : null), $problems ? $problems[0]['title'] : ($none->isEmpty() ? 'Up to date' : 'No backup yet: '.$none->pluck('name')->implode(', ')));
        foreach (Integrations::checks() as $c) {
            $add(...$c);
        }
        $add('Server', true, 'PHP '.PHP_MAJOR_VERSION.'.'.PHP_MINOR_VERSION);

        return $checks;
    }

    /** @return array<string, int> */
    public static function queues(): array
    {
        return ['emails' => EmailMessage::whereIn('status', ['queued', 'sending'])->count(), 'notices' => NoticeSend::where('status', 'queued')->count(),
            'failed' => NoticeSend::where('status', 'failed')->where('updated_at', '>', now()->subDays(7))->count() + EmailMessage::where('status', 'failed')->where('updated_at', '>', now()->subDays(7))->count()];
    }

    /* ── The website, as a visitor gets it ── */

    /** @return array{ok: bool, ms: int, note: string, fails: int, since: int, at: int, cert: ?int}|null */
    public static function site(): ?array
    {
        return Cache::get('site-check');
    }

    public static function probe(): void
    {
        $url = rtrim((string) config('app.url'), '/').'/';
        $before = self::site();
        $start = microtime(true);
        try {
            $r = Http::withHeaders(['User-Agent' => 'Dashboard health check', 'Accept' => 'text/html'])->timeout(20)->connectTimeout(10)->get($url);
            $ok = $r->successful() && str_contains($r->body(), '</html>');
            $note = $ok ? '' : ($r->successful() ? 'The page is incomplete' : 'It answers with error '.$r->status());
        } catch (\Throwable) {
            [$ok, $note] = [false, 'It does not answer'];
        }
        $fails = $ok ? 0 : ($before['fails'] ?? 0) + 1;
        Cache::forever('site-check', ['ok' => $ok, 'ms' => (int) ((microtime(true) - $start) * 1000), 'note' => $note, 'fails' => $fails, 'since' => $fails > 1 ? $before['since'] : now()->timestamp, 'at' => now()->timestamp, 'cert' => self::certificate($url)]);
    }

    private static function certificate(string $url): ?int
    {
        if (app()->runningUnitTests() || ! str_starts_with($url, 'https://')) {
            return null;
        }
        $host = parse_url($url, PHP_URL_HOST);
        $line = @stream_socket_client("ssl://$host:443", $code, $why, 10, STREAM_CLIENT_CONNECT, stream_context_create(['ssl' => ['capture_peer_cert' => true, 'verify_peer' => false, 'verify_peer_name' => false, 'SNI_enabled' => true, 'peer_name' => $host]]));
        $cert = $line ? openssl_x509_parse(stream_context_get_params($line)['options']['ssl']['peer_certificate'] ?? '') : null;

        return $cert ? (int) $cert['validTo_time_t'] : null;
    }

    /** What is wrong right now, for the notifications. One failed check can be a hiccup, two in a row are not. */
    public static function problems(): array
    {
        $found = [];
        $page = route('admin.automation.health', [], false);
        $add = function (string $type, string $key, string $tone, string $title, string $sub, $at) use (&$found, $page) {
            $found[] = compact('type', 'key', 'tone', 'title', 'sub', 'at') + ['url' => $page];
        };
        if ($s = self::site()) {
            $s['fails'] >= 2 && $add('system.website', 'site-down-'.$s['since'], 'bad', 'The website is not working', $s['note'], Carbon::createFromTimestamp($s['since'], config('app.timezone')));
            if ($s['cert'] && $s['cert'] < now()->addDays(14)->timestamp) {
                $end = Carbon::createFromTimestamp($s['cert'], config('app.timezone'));
                $add('system.website', 'site-cert-'.$end->format('Ymd'), 'bad', 'The security certificate of the website is ending', 'Valid until '.$end->format('j M Y').'. After that visitors see a warning.', now()->startOfDay());
            }
        }
        if (! Jobs::alive()) {
            $seen = Jobs::seen();
            $add('system.jobs', 'jobs-'.($seen ? 'stopped-'.date('Ymd', $seen) : 'missing'), 'bad', 'Background jobs are not running', $seen ? 'They stopped. Check the cron job in the hosting panel.' : 'Add the cron job in the hosting panel. Until then backups, reminders and emails wait.', now()->startOfDay());
        }
        foreach (Integration::where('active', true)->get()->filter->failing as $i) {
            $add('integration.failed', 'integration-'.$i->key.'-'.($i->last_ok_at?->timestamp ?? 0), 'bad', (Integrations::all()[$i->key]['name'] ?? $i->key).' is not working', $i->last_error, $i->last_error_at);
            $found[array_key_last($found)]['url'] = $i->key === 'assistant' ? route('admin.assistant.settings', [], false) : route('admin.integrations.show', $i->key, false);
        }
        foreach (Jobs::states() as $j) {
            if ($j['error']) {
                $add('system.jobs', 'job-'.$j['name'].'-'.$j['failed']->format('Ymd'), 'bad', 'A background job failed', $j['label'].': '.\Illuminate\Support\Str::limit($j['error'], 120), $j['failed']);
            }
        }

        return $found;
    }
}
