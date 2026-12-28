<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** What an entry looked like after one save. Earlier versions are never changed. */
class KnowledgeVersion extends Model
{
    public const UPDATED_AT = null;

    /** The parts of an entry that make a new version when they change */
    public const CONTENT = ['title', 'description', 'body', 'url', 'hex'];

    protected $guarded = [];

    public function item()
    {
        return $this->belongsTo(KnowledgeItem::class, 'item_id');
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function getPreviewsAttribute(): bool
    {
        return $this->path && in_array($this->mime, config('knowledge.previews'));
    }

    public function getIsImageAttribute(): bool
    {
        return $this->previews && str_starts_with($this->mime, 'image/');
    }

    public function getReadableSizeAttribute(): string
    {
        return $this->size >= 1048576 ? round($this->size / 1048576, 1).' MB' : max(1, round($this->size / 1024)).' KB';
    }
}
