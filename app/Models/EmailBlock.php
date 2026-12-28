<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** An address that must not get campaigns, or nothing at all. */
class EmailBlock extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['email', 'reason', 'note'];

    /** A block that stops everything is never weakened to one that only stops campaigns. */
    public static function put(string $email, string $reason, ?string $note = null): void
    {
        $email = mb_strtolower(trim($email));
        $old = static::where('email', $email)->first();
        if (! $old) {
            static::create(['email' => $email, 'reason' => $reason, 'note' => $note]);
        } elseif (config('email.block_reasons')[$reason][1] && ! config('email.block_reasons')[$old->reason][1]) {
            $old->update(['reason' => $reason, 'note' => $note]);
        }
    }

    /** Why this address cannot get such an email, or null. */
    public static function reasonFor(string $email, bool $campaign): ?string
    {
        $reason = static::where('email', mb_strtolower($email))->value('reason');
        [$label, $all] = config('email.block_reasons')[$reason] ?? [null, false];

        return $campaign || $all ? $label : null;
    }
}
