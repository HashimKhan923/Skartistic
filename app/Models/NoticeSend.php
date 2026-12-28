<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One notification on its way by email or to a phone. */
class NoticeSend extends Model
{
    protected $guarded = [];

    protected $casts = ['next_at' => 'datetime', 'sent_at' => 'datetime'];

    public function notice()
    {
        return $this->belongsTo(Notice::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function message()
    {
        return $this->belongsTo(EmailMessage::class, 'message_id');
    }

    /** For an email, the mail server has the last word. @return array{0: string, 1: string, 2: ?string} */
    public function getBadgeAttribute(): array
    {
        if ($this->status === 'sent' && $this->message) {
            return [...$this->message->badge, $this->message->error];
        }

        return [...['queued' => ['Waiting', 'badge-yellow'], 'sent' => ['Accepted', 'badge-ok'], 'failed' => ['Failed', 'badge-red'], 'skipped' => ['Not needed', 'badge-yellow']][$this->status], $this->error];
    }
}
