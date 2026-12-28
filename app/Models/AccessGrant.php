<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Extra access for one person: an ability ("invoice.view") or a single record, optionally until a date. */
class AccessGrant extends Model
{
    protected $fillable = ['user_id', 'ability', 'subject_type', 'subject_id', 'expires_at', 'reason', 'granted_by', 'revoked_at', 'revoked_by'];

    protected $casts = ['expires_at' => 'datetime', 'revoked_at' => 'datetime'];

    public function scopeActive($query)
    {
        return $query->whereNull('revoked_at')->where(fn ($q) => $q->whereNull('expires_at')->orWhere('expires_at', '>', now()));
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function granter()
    {
        return $this->belongsTo(User::class, 'granted_by');
    }

    public function subject()
    {
        return $this->morphTo();
    }

    public function getStateAttribute(): string
    {
        return $this->revoked_at ? 'Revoked' : ($this->expires_at?->isPast() ? 'Expired' : 'Active');
    }

    public function getLabelAttribute(): string
    {
        if ($this->ability) {
            [$section, $action] = explode('.', $this->ability);

            return (config("access.sections.$section.label") ?? $section).': '.strtolower(config("access.actions.$action") ?? $action);
        }

        return ucfirst($this->subject_type).': '.($this->subject?->number ?? $this->subject?->name ?? $this->subject?->title ?? 'deleted record');
    }
}
