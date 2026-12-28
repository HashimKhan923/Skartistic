<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/** One email to one person: first a place in the queue, then its history. */
class EmailMessage extends Model
{
    protected $guarded = [];

    protected $casts = ['data' => 'array', 'attachments' => 'array', 'money' => 'boolean', 'next_at' => 'datetime', 'claimed_at' => 'datetime', 'sent_at' => 'datetime', 'opened_at' => 'datetime', 'clicked_at' => 'datetime', 'unsubscribed_at' => 'datetime', 'bounced_at' => 'datetime'];

    public static function token(): string
    {
        return Str::lower(Str::random(40));
    }

    public function campaign()
    {
        return $this->belongsTo(EmailCampaign::class);
    }

    public function contact()
    {
        return $this->belongsTo(EmailContact::class);
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function account()
    {
        return $this->belongsTo(EmailAccount::class);
    }

    public function subject()
    {
        return $this->morphTo();
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function clicks()
    {
        return $this->hasMany(EmailClick::class, 'message_id')->latest('id');
    }

    /** Emails to clients this person may read: only for clients they see, and amounts only with that permission. */
    public function scopeReadableBy(Builder $query, User $user): Builder
    {
        return $query->whereIn('kind', ['client', 'inside'])
            ->when(! $user->allowed('invoice.sensitive'), fn ($q) => $q->where('money', false))
            ->when(! $user->allowed('messages.view'), fn ($q) => $q->where('kind', '!=', 'inside'))
            ->when(! $user->isSuper(), fn ($q) => $q->where(fn ($w) => $w->where('created_by', $user->id)->orWhere('kind', 'inside')->orWhereIn('client_id', Client::visibleTo($user)->select('clients.id'))));
    }

    public function getBadgeAttribute(): array
    {
        return config('email.message_statuses')[$this->status];
    }

    public function getTypeAttribute(): string
    {
        return $this->workflow ? config("email.workflows.$this->workflow.label", $this->workflow) : ($this->kind === 'campaign' ? 'Campaign' : 'Personal message');
    }

    public function activityUrl(): string
    {
        return route('admin.clientmail.show', $this->id, false);
    }
}
