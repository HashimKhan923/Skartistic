<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailCampaign extends Model
{
    protected $fillable = ['name', 'template_id', 'account_id', 'subject', 'preheader', 'from_name', 'audience', 'created_by'];

    protected $attributes = ['status' => 'draft'];

    protected $casts = ['audience' => 'array', 'scheduled_at' => 'datetime', 'started_at' => 'datetime', 'finished_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleting(fn ($c) => $c->status !== 'draft' ? throw new \DomainException('Only drafts can be deleted. This campaign is part of the sending history.') : null);
    }

    public function template()
    {
        return $this->belongsTo(EmailTemplate::class);
    }

    public function account()
    {
        return $this->belongsTo(EmailAccount::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function messages()
    {
        return $this->hasMany(EmailMessage::class, 'campaign_id');
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        return config('email.campaign_statuses')[$this->status];
    }

    /** Changes when anything a reader would notice changes, so an approval counts only for what was approved. */
    public function getFingerprintAttribute(): string
    {
        return sha1(json_encode([$this->template_id, $this->account_id, $this->subject, $this->preheader, $this->from_name, $this->audience, $this->template?->render($this->preheader)]));
    }

    public function activityUrl(): string
    {
        return route('admin.email.campaigns.show', $this->id, false);
    }
}
