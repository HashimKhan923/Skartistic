<?php

namespace App\Support;

use App\Models\Backup;
use App\Models\Integration;

/** Keeps a second copy of the newest backups outside this server. */
class Offsite
{
    private const TRIES = 5;

    /** One copy at a time: the newest checked backup of each kind that is not in the cloud yet. */
    public static function run(bool $force = false): ?Backup
    {
        if (! $store = CloudStore::connected()) {
            return null;
        }
        @set_time_limit(0);
        self::tidy($store);
        foreach (array_keys(config('ops.backup_kinds')) as $kind) {
            $b = Backup::where('kind', $kind)->where('status', 'success')->where('verified', true)->whereNotNull('file')->whereNull('removed_at')->where('source', '!=', 'safety')->latest('id')->first();
            if (! $b || $b->offsite_at || ! $b->isHere() || (! $force && $b->offsite_tries >= self::TRIES)) {
                continue;
            }
            $b->forceFill(['offsite_tries' => min(250, $b->offsite_tries + 1)])->save();
            try {
                $key = $store->name($b->kind.'/'.$b->file);
                $store->put($key, $b->path(), $b->sha256);
            } catch (\DomainException $e) {
                Integrations::note('offsite', false, $b->number.' was not copied. '.$e->getMessage());
                throw $e;
            }
            $b->forceFill(['offsite_key' => $key, 'offsite_at' => now()])->save();
            Integrations::note('offsite', true, $b->number.' ('.$b->readable_size.') copied and checked', true);

            return $b;
        }

        return null;
    }

    /** Old copies go after the chosen number of days. The newest of each kind always stays. */
    private static function tidy(CloudStore $store): void
    {
        $days = (int) Integration::for('offsite')->get('days', 60);
        foreach (Backup::whereNotNull('offsite_key')->where('offsite_at', '<', now()->subDays($days))->oldest('id')->limit(10)->get() as $b) {
            if (! Backup::where('kind', $b->kind)->whereNotNull('offsite_key')->where('id', '>', $b->id)->exists()) {
                continue;
            }
            $store->delete($b->offsite_key);
            $b->forceFill(['offsite_key' => null])->save();
        }
    }
}
