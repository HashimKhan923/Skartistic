<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One copy. It is successful only after the finished file was opened and checked. */
class Backup extends Model
{
    protected $fillable = ['plan_id', 'kind', 'source', 'started_at', 'location', 'created_by'];

    protected $attributes = ['status' => 'running'];

    protected $casts = ['started_at' => 'datetime', 'finished_at' => 'datetime', 'verified_at' => 'datetime', 'tested_at' => 'datetime', 'downloaded_at' => 'datetime', 'removed_at' => 'datetime', 'offsite_at' => 'datetime', 'verified' => 'boolean', 'test_ok' => 'boolean'];

    public function plan()
    {
        return $this->belongsTo(BackupPlan::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function restores()
    {
        return $this->hasMany(BackupRestore::class)->latest('id');
    }

    public function path(): ?string
    {
        return $this->file ? rtrim(config('ops.backup_path'), '/\\').DIRECTORY_SEPARATOR.basename($this->file) : null;
    }

    public function isHere(): bool
    {
        return $this->file && ! $this->removed_at && is_file($this->path());
    }

    public function canRestore(): bool
    {
        return $this->status === 'success' && in_array($this->kind, ['database', 'documents', 'media']) && $this->isHere();
    }

    public function getNumberAttribute(): string
    {
        return 'BKP-'.str_pad((string) $this->id, 4, '0', STR_PAD_LEFT);
    }

    public function getReadableSizeAttribute(): string
    {
        return $this->size === null ? '' : \App\Support\Vault::size($this->size);
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        return ['running' => ['Running', 'badge-purple'], 'success' => ['Successful', 'badge-ok'], 'failed' => ['Failed', 'badge-red']][$this->status];
    }
}
