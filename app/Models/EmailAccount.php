<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A mailbox that sends for us. The password is stored encrypted and never shown again. */
class EmailAccount extends Model
{
    protected $fillable = ['name', 'email', 'reply_to', 'provider', 'host', 'port', 'imap_host', 'imap_port', 'username', 'password', 'hourly_limit', 'daily_limit', 'active'];

    protected $hidden = ['password'];

    protected $casts = ['password' => 'encrypted', 'is_default' => 'boolean', 'active' => 'boolean', 'last_ok_at' => 'datetime', 'last_error_at' => 'datetime', 'wait_until' => 'datetime', 'bounces_at' => 'datetime'];

    public static function main(): ?self
    {
        return static::where('active', true)->orderByDesc('is_default')->orderBy('id')->first();
    }

    public function getDomainAttribute(): string
    {
        return strtolower(substr((string) strrchr($this->email, '@'), 1));
    }

    public function sentSince(\DateTimeInterface $when): int
    {
        return EmailMessage::where('account_id', $this->id)->where('sent_at', '>', $when)->count();
    }

    /** How many more emails may go out now. */
    public function room(): int
    {
        return max(0, min($this->hourly_limit - $this->sentSince(now()->subHour()), $this->daily_limit - $this->sentSince(now()->subDay())));
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        return match (true) {
            ! $this->active => ['Switched off', 'badge-yellow'],
            $this->last_error_at && (! $this->last_ok_at || $this->last_error_at->gt($this->last_ok_at)) => ['Not working', 'badge-red'],
            (bool) $this->last_ok_at => ['Connected', 'badge-ok'],
            default => ['Not tested', 'badge-warn'],
        };
    }
}
