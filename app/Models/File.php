<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** A private file. It has no public address: every download goes through FileController and its access checks. */
class File extends Model
{
    protected $fillable = ['subject_type', 'subject_id', 'name', 'category', 'path', 'mime', 'size', 'uploaded_by'];

    protected static function booted(): void
    {
        static::creating(fn (File $file) => $file->uuid ??= (string) Str::uuid());
        static::deleted(fn (File $file) => Storage::disk('local')->delete($file->path));
    }

    public function subject()
    {
        return $this->morphTo();
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getReadableSizeAttribute(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, round($this->size / 1024)).' KB';
    }
}
