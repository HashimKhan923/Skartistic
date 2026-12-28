<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

class BusinessEvent
{
    /**
     * Runs the work for an event once, however often it is triggered. The key and the work are saved
     * together, so a failure leaves nothing behind and can be tried again. Returns false for a repeat.
     */
    public static function once(string $key, callable $work): bool
    {
        return DB::transaction(function () use ($key, $work) {
            if (! DB::table('business_events')->insertOrIgnore(['event_key' => $key, 'created_at' => now()])) {
                return false;
            }
            $work();

            return true;
        });
    }
}
