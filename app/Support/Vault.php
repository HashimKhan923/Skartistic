<?php

namespace App\Support;

use App\Models\Backup;
use App\Models\BackupPlan;
use App\Models\BackupRestore;
use App\Models\Setting;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use ZipArchive;

/** Makes, checks, tests, removes and restores backups. */
class Vault
{
    private const TRIES = 3;

    public static function dir(): string
    {
        $dir = rtrim(config('ops.backup_path'), '/\\');
        if (! is_dir($dir)) {
            @mkdir($dir, 0700, true);
        }
        if (! is_dir($dir) || ! is_writable($dir)) {
            throw new \DomainException('The backup folder cannot be written to.');
        }

        return $dir;
    }

    /** Called by the scheduler. One backup at a time keeps the server responsive. */
    public static function runDue(): ?Backup
    {
        self::closeStuck();
        foreach (BackupPlan::where('active', true)->where('kind', '!=', 'external')->orderBy('id')->get() as $plan) {
            if (! $slot = $plan->slot()) {
                continue;
            }
            $since = $plan->backups()->where('source', 'schedule')->where('started_at', '>=', $slot)->get();
            $last = $since->first();
            if ($since->contains('status', 'success') || $last?->status === 'running' || $since->count() >= self::TRIES || $last?->started_at->gt(now()->subMinutes(20))) {
                continue;
            }

            return self::make(self::start($plan, 'schedule'));
        }

        return null;
    }

    public static function start(BackupPlan $plan, string $source): Backup
    {
        if ($plan->isExternal()) {
            throw new \DomainException('This system makes its own backups. Record the result here instead.');
        }
        self::closeStuck();
        if (Backup::where('kind', $plan->kind)->where('status', 'running')->exists()) {
            throw new \DomainException('This backup is already running.');
        }

        return Backup::create(['plan_id' => $plan->id, 'kind' => $plan->kind, 'source' => $source, 'started_at' => now(), 'location' => 'This server, private folder', 'created_by' => $source === 'schedule' ? null : auth()->id()]);
    }

    public static function make(Backup $backup): Backup
    {
        @set_time_limit(0);
        @ignore_user_abort(true);
        $path = null;
        try {
            $name = $backup->kind.'-'.now()->format('Ymd-His').'-'.Str::lower(Str::random(12)).($backup->kind === 'database' ? '.sql.gz' : '.zip');
            $path = self::dir().DIRECTORY_SEPARATOR.$name;
            $done = $backup->kind === 'database' ? Dump::write($path)['rows'] : self::archive($backup->kind, $path);
            @chmod($path, 0600);
            $backup->forceFill(['file' => $name, 'items' => $done, 'size' => filesize($path), 'sha256' => hash_file('sha256', $path), 'structure' => $backup->kind === 'database' ? Dump::structure() : null]);
            $backup->forceFill(['check_note' => self::inspect($backup), 'verified' => true, 'verified_at' => now(), 'status' => 'success', 'finished_at' => now()])->save();
            self::prune($backup);
        } catch (\Throwable $e) {
            $e instanceof \DomainException || report($e);
            $path && is_file($path) && @unlink($path);
            $backup->forceFill(['status' => 'failed', 'finished_at' => now(), 'error' => Str::limit(self::plain($e), 1000), 'file' => null] + ($backup->file ? ['verified' => false, 'verified_at' => now()] : []))->save();
        }

        return $backup;
    }

    /** Opens the finished file and reads all of it. Throws when anything is missing or damaged. */
    private static function inspect(Backup $backup): string
    {
        $path = $backup->path();
        if (! $path || ! is_file($path)) {
            throw new \RuntimeException('The backup file is missing.');
        }
        if (hash_file('sha256', $path) !== $backup->sha256) {
            throw new \RuntimeException('The backup file was changed or damaged after it was made.');
        }
        if ($backup->kind === 'database') {
            $tables = Dump::verify($path);

            return 'Read back in full: '.count($tables).' tables, '.number_format(array_sum($tables)).' rows';
        }
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::RDONLY) !== true) {
            throw new \RuntimeException('The backup archive cannot be opened.');
        }
        $files = 0;
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            $in = $zip->getStream($stat['name']);
            $hash = hash_init('crc32b');
            while ($in && ! feof($in) && ($part = fread($in, 262144)) !== false) {
                hash_update($hash, $part);
            }
            if (! $in || hexdec(hash_final($hash)) !== ($stat['crc'] & 0xFFFFFFFF)) {
                throw new \RuntimeException('A file in the archive is damaged: '.$stat['name']);
            }
            fclose($in);
            $files++;
        }
        $zip->close();
        if ($files - 1 !== (int) $backup->items) {
            throw new \RuntimeException('The archive does not hold every file.');
        }

        return 'Read back in full: '.number_format($files - 1).' '.Str::plural('file', $files - 1);
    }

    /** Checks an existing copy again, on request. */
    public static function recheck(Backup $backup): bool
    {
        @set_time_limit(0);
        try {
            $backup->forceFill(['check_note' => self::inspect($backup), 'verified' => true]);
        } catch (\Throwable $e) {
            $backup->forceFill(['check_note' => Str::limit(self::plain($e), 480), 'verified' => false]);
        }
        $backup->forceFill(['verified_at' => now()])->save();

        return $backup->verified;
    }

    /** A trial restoration that touches no live data: temporary tables for the database, a throw-away folder for files. */
    public static function test(Backup $backup): bool
    {
        @set_time_limit(0);
        $dir = null;
        try {
            if (! $backup->isHere()) {
                throw new \DomainException('This copy is no longer on the server.');
            }
            self::inspect($backup);
            if ($backup->kind === 'database') {
                $r = Dump::rehearse($backup->path());
                $note = "Loaded into temporary tables: {$r['tables']} tables, ".number_format($r['rows']).' rows';
            } else {
                $dir = self::unpack($backup);
                $note = 'Unpacked into a temporary folder: '.number_format(count(File::allFiles($dir, true)) - 1).' files';
            }
            $backup->forceFill(['test_ok' => true, 'test_note' => $note]);
        } catch (\Throwable $e) {
            $backup->forceFill(['test_ok' => false, 'test_note' => Str::limit(self::plain($e), 480)]);
        } finally {
            $dir && File::deleteDirectory($dir);
        }
        $backup->forceFill(['tested_at' => now()])->save();

        return $backup->test_ok;
    }

    /** Carries out an authorised restoration. A fresh copy is made first, so it can be undone. */
    public static function restore(BackupRestore $restore): BackupRestore
    {
        @set_time_limit(0);
        @ignore_user_abort(true);
        $backup = $restore->backup;
        if (! $restore->isUsable()) {
            throw new \DomainException('This restoration is not authorised, or the authorisation is older than a day.');
        }
        if (! $backup->canRestore()) {
            throw new \DomainException('This copy is no longer on the server.');
        }
        // Two people pressing the button together must not restore twice
        if (! BackupRestore::whereKey($restore->id)->where('status', 'approved')->update(['status' => 'running', 'started_at' => now(), 'run_by' => auth()->id()])) {
            throw new \DomainException('This restoration was already started.');
        }
        $restore->refresh();
        $dir = null;
        $by = auth()->user();
        try {
            self::inspect($backup);
            $safety = Backup::create(['kind' => $backup->kind, 'source' => 'safety', 'started_at' => now(), 'location' => 'This server, private folder', 'created_by' => $by->id]);
            self::make($safety);
            $restore->forceFill(['safety_id' => $safety->id])->save();
            if ($safety->status !== 'success') {
                throw new \DomainException('Nothing was restored, because the safety copy of the present data failed: '.$safety->error);
            }
            if ($backup->kind === 'database') {
                $result = number_format(Dump::load($backup->path())).' rows were put back and counted.';
                Cache::flush();
            } else {
                $dir = self::unpack($backup);
                $result = number_format(self::putBack($backup->kind, $dir)).' files were put back. Newer files were left in place.';
            }
            $restore->forceFill(['status' => 'done', 'result' => $result]);
        } catch (\Throwable $e) {
            $e instanceof \DomainException || report($e);
            $restore->forceFill(['status' => 'failed', 'result' => Str::limit(self::plain($e), 1000)]);
        } finally {
            $dir && File::deleteDirectory($dir);
        }
        $restore->forceFill(['finished_at' => now()])->save();
        Audit::record($restore->status === 'done' ? 'restored' : 'restore_failed', $restore, $restore->number.' from '.$backup->number.', by '.$by->name);

        return $restore;
    }

    /** Folders that belong to each kind, by their name inside the archive. */
    private static function roots(string $kind): array
    {
        return match ($kind) {
            'documents' => ['private' => storage_path('app/private')],
            'media'     => ['storage' => storage_path('app/public'), 'uploads' => public_path('uploads')],
            'website'   => ['website' => base_path()],
        };
    }

    private static function archive(string $kind, string $path): int
    {
        $zip = new ZipArchive;
        if ($zip->open($path, ZipArchive::CREATE | ZipArchive::EXCL) !== true) {
            throw new \RuntimeException('The backup archive could not be created.');
        }
        $zip->addFromString('BACKUP.txt', ucfirst($kind).' backup of '.config('app.name').', '.now()->toDateTimeString()."\n".($kind === 'website' ? "Without the .env file, the installed packages and uploads.\n" : ''));
        $files = 0;
        foreach (self::roots($kind) as $prefix => $root) {
            foreach (self::files($kind, $root) as $file => $short) {
                $zip->addFile($file, "$prefix/$short") || throw new \RuntimeException('A file could not be added: '.$short);
                // Pictures and videos are compressed already
                if (preg_match('/\.(jpe?g|png|webp|gif|mp4|webm|zip|gz|woff2?|pdf|docx|xlsx|pptx)$/i', $file)) {
                    $zip->setCompressionName("$prefix/$short", ZipArchive::CM_STORE);
                }
                $files++;
            }
        }
        if (! $zip->close()) {
            throw new \RuntimeException('The backup archive could not be written completely. The storage may be full.');
        }

        return $files;
    }

    /** @return \Generator<string, string> full path => path inside the folder */
    private static function files(string $kind, string $root): \Generator
    {
        if (! is_dir($root)) {
            return;
        }
        $vault = realpath(self::dir());
        $skip = $kind === 'website' ? ['vendor', 'node_modules', 'storage', '.git', '.env', 'public/uploads', 'public/storage', '.idea', '.vscode'] : [];
        $short = fn ($file) => str_replace('\\', '/', ltrim(substr($file->getPathname(), strlen($root)), '/\\'));
        $walk = new \RecursiveIteratorIterator(new \RecursiveCallbackFilterIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS), function ($file) use ($vault, $skip, $short) {
            $name = $short($file);

            return ! $file->isLink() && $file->getRealPath() !== $vault && ! in_array($name, $skip) && ! str_starts_with($name, '.env');
        }));
        foreach ($walk as $file) {
            if ($file->isFile() && $file->isReadable()) {
                yield $file->getPathname() => $short($file);
            }
        }
    }

    private static function unpack(Backup $backup): string
    {
        $dir = self::dir().DIRECTORY_SEPARATOR.'work-'.Str::lower(Str::random(12));
        mkdir($dir, 0700);
        $zip = new ZipArchive;
        if ($zip->open($backup->path(), ZipArchive::RDONLY) !== true || ! $zip->extractTo($dir)) {
            File::deleteDirectory($dir);
            throw new \RuntimeException('The archive could not be unpacked.');
        }
        $zip->close();

        return $dir;
    }

    private static function putBack(string $kind, string $dir): int
    {
        $count = 0;
        foreach (self::roots($kind) as $prefix => $root) {
            foreach (is_dir("$dir/$prefix") ? File::allFiles("$dir/$prefix", true) : [] as $file) {
                $target = $root.'/'.str_replace('\\', '/', $file->getRelativePathname());
                File::ensureDirectoryExists(dirname($target));
                if (! File::copy($file->getPathname(), $target)) {
                    throw new \RuntimeException('A file could not be put back: '.$file->getRelativePathname());
                }
                $count++;
            }
        }

        return $count;
    }

    /** Old copies make room for new ones. The newest successful copy always stays; safety copies stay for 30 days. */
    private static function prune(Backup $new): void
    {
        $old = $new->plan
            ? $new->plan->backups()->where('status', 'success')->whereNull('removed_at')->get()->slice(max(1, $new->plan->keep))
            : collect();
        $old = $old->concat(Backup::where('source', 'safety')->whereNull('removed_at')->whereNotNull('file')->where('started_at', '<', now()->subDays(30))->get());
        foreach ($old as $backup) {
            if (BackupRestore::where('backup_id', $backup->id)->whereIn('status', ['waiting', 'approved', 'running'])->exists()) {
                continue;
            }
            is_file($backup->path()) && @unlink($backup->path());
            $backup->forceFill(['removed_at' => now()])->save();
        }
    }

    /** A job that was cut off never reports back, so it is marked as failed. */
    public static function closeStuck(): void
    {
        Backup::where('status', 'running')->where('started_at', '<', now()->subHours(2))->get()->each(fn ($b) => $b->forceFill(['status' => 'failed', 'finished_at' => now(), 'error' => 'It stopped before it was finished.'])->save());
        BackupRestore::where('status', 'running')->where('started_at', '<', now()->subHours(2))->get()->each(fn ($r) => $r->forceFill(['status' => 'failed', 'finished_at' => now(), 'result' => 'It stopped before it was finished. Check the data.'])->save());
    }

    public static function used(): int
    {
        return (int) Backup::whereNull('removed_at')->whereNotNull('file')->where('status', 'success')->sum('size');
    }

    public static function limit(): int
    {
        return (int) ((float) Setting::get('backup_limit_gb', config('ops.backup_limit_gb')) * 1073741824);
    }

    /** @return array<int, array{key: string, title: string, sub: string, at: \Carbon\Carbon, url: string}> what an administrator has to look at */
    public static function problems(): array
    {
        $found = [];
        foreach (BackupPlan::with(['last', 'lastGood'])->where('active', true)->orderBy('id')->get() as $plan) {
            if ($plan->last?->status === 'failed') {
                $found[] = ['key' => 'backup-failed-'.$plan->last->id, 'title' => $plan->name.' backup failed', 'sub' => Str::limit((string) $plan->last->error, 90), 'at' => $plan->last->started_at, 'url' => route('admin.backups.show', $plan->last, false)];
            } elseif ($plan->is_stale) {
                $good = $plan->lastGood?->started_at;
                $found[] = ['key' => 'backup-stale-'.$plan->id.'-'.($good?->format('Ymd') ?? 'none'), 'title' => $plan->name.': no recent backup', 'sub' => $good ? 'Last successful one: '.$good->format('j M Y, H:i') : 'There is no successful backup yet', 'at' => now()->startOfDay(), 'url' => route('admin.backups.index', [], false)];
            }
        }
        foreach (Backup::where('verified', false)->where('status', 'success')->whereNull('removed_at')->latest('id')->take(3)->get() as $b) {
            $found[] = ['key' => 'backup-bad-'.$b->id, 'title' => $b->number.' did not pass its check', 'sub' => (string) $b->check_note, 'at' => $b->verified_at, 'url' => route('admin.backups.show', $b, false)];
        }
        if (self::limit() && self::used() > self::limit() * 0.9) {
            $found[] = ['key' => 'backup-space-'.today()->format('Ym'), 'title' => 'Backup storage is nearly full', 'sub' => self::size(self::used()).' of '.self::size(self::limit()).' used', 'at' => now()->startOfDay(), 'url' => route('admin.backups.index', [], false)];
        }

        return $found;
    }

    public static function size(int $bytes): string
    {
        return match (true) {
            $bytes >= 1073741824 => round($bytes / 1073741824, 1).' GB',
            $bytes >= 1048576    => round($bytes / 1048576, 1).' MB',
            default              => max(1, (int) round($bytes / 1024)).' KB',
        };
    }

    /** Database errors carry whole statements with data in them; those stay in the log. */
    private static function plain(\Throwable $e): string
    {
        return $e instanceof \PDOException ? 'The database reported an error. The details are in the server log.' : $e->getMessage();
    }
}
