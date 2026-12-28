<?php

namespace App\Models;

use App\Support\Audit;
use Illuminate\Database\Eloquent\Model;

/** Written once and never changed. The signature shows if a row was edited directly in the database. */
class AuditLog extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['old_values' => 'array', 'new_values' => 'array'];

    protected static function booted(): void
    {
        static::updating(fn () => throw new \LogicException('Audit records cannot be changed.'));
        static::deleting(fn () => throw new \LogicException('Audit records cannot be deleted.'));
    }

    public function getIsIntactAttribute(): bool
    {
        return hash_equals((string) $this->signature, Audit::sign($this->getAttributes()));
    }
}
