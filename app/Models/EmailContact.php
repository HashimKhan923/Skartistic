<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/** Someone in the email address book. Being here is not permission to send campaigns; "subscribed" is. */
class EmailContact extends Model
{
    protected $fillable = ['name', 'email', 'company', 'phone', 'category', 'tags', 'status', 'source', 'consent', 'consent_at', 'client_id', 'created_by'];

    protected $attributes = ['status' => 'none', 'category' => 'other'];

    protected $casts = ['consent_at' => 'datetime'];

    public function setEmailAttribute(?string $value): void
    {
        $this->attributes['email'] = mb_strtolower(trim((string) $value));
    }

    public function groups()
    {
        return $this->belongsToMany(EmailGroup::class, 'email_contact_group', 'contact_id', 'group_id')->orderBy('name');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function messages()
    {
        return $this->hasMany(EmailMessage::class, 'contact_id')->latest('id');
    }

    public function block()
    {
        return $this->hasOne(EmailBlock::class, 'email', 'email');
    }

    /** People who agreed to campaigns and whose address is not blocked. */
    public function scopeReachable(Builder $query): Builder
    {
        return $query->where('status', 'subscribed')->whereNotExists(fn ($q) => $q->from('email_blocks')->whereColumn('email_blocks.email', 'email_contacts.email'));
    }

    public function getTagListAttribute(): array
    {
        return array_values(array_filter(explode(',', (string) $this->tags)));
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        if ($this->block && $this->block->reason !== 'unsubscribed') {
            return [config('email.block_reasons')[$this->block->reason][0], 'badge-red'];
        }

        return config('email.contact_statuses')[$this->status];
    }

    public function activityUrl(): string
    {
        return route('admin.email.contacts.edit', $this->id, false);
    }
}
