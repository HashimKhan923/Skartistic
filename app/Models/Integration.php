<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The connection to one outside service. Its keys are stored encrypted and never shown again. */
class Integration extends Model
{
    protected $fillable = ['key'];

    protected $attributes = ['active' => false];

    protected $casts = ['active' => 'boolean', 'config' => 'encrypted:array', 'last_ok_at' => 'datetime', 'last_error_at' => 'datetime'];

    protected $hidden = ['config'];

    public static function for(string $key): self
    {
        return self::firstOrNew(['key' => $key]);
    }

    public function get(string $name, mixed $default = null): mixed
    {
        return ($this->config ?? [])[$name] ?? $default;
    }

    public function getFailingAttribute(): bool
    {
        return $this->active && $this->last_error_at && (! $this->last_ok_at || $this->last_error_at->gt($this->last_ok_at));
    }
}
