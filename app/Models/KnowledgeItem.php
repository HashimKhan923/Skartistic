<?php

namespace App\Models;

use App\Support\Library;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** One entry of the Knowledge Base. Who may see it is decided by App\Support\Library. */
class KnowledgeItem extends Model
{
    protected $fillable = ['folder_id', 'kind', 'title', 'description', 'body', 'url', 'hex', 'language', 'tags', 'department', 'owner_id', 'roles', 'status'];

    protected $attributes = ['status' => 'draft', 'version' => 1];

    protected $casts = ['roles' => 'array', 'published_at' => 'datetime'];

    protected static function booted(): void
    {
        static::deleting(function (KnowledgeItem $item): void {
            $item->doomed = $item->versions()->whereNotNull('path')->pluck('path')->unique()->all();
        });
        static::deleted(fn (KnowledgeItem $item) => Storage::disk('local')->delete($item->doomed));
    }

    /** Files to remove together with the entry */
    public array $doomed = [];

    public function folder()
    {
        return $this->belongsTo(KnowledgeFolder::class);
    }

    public function versions()
    {
        return $this->hasMany(KnowledgeVersion::class, 'item_id')->latest('version');
    }

    public function current()
    {
        return $this->belongsTo(KnowledgeVersion::class, 'version_id');
    }

    public function owner()
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function editor()
    {
        return $this->belongsTo(User::class, 'updated_by');
    }

    public function scopeVisibleTo(Builder $query, ?User $user, ?string $section = null): Builder
    {
        return (new Library($user))->limit($query);
    }

    public function isVisibleTo(?User $user): bool
    {
        return static::visibleTo($user)->whereKey($this->getKey())->exists();
    }

    public function accessSection(): string
    {
        return 'knowledge';
    }

    /** @return array<int, string> */
    public function getTagListAttribute(): array
    {
        return array_values(array_filter(explode(',', (string) $this->tags)));
    }

    /** "44, 36, 100" */
    public function getRgbAttribute(): ?string
    {
        return $this->hex ? implode(', ', sscanf($this->hex, '#%02x%02x%02x')) : null;
    }

    /** The text as safe HTML: raw HTML is shown as text and script links are dropped. */
    public function getHtmlAttribute(): string
    {
        return Str::markdown((string) $this->body, ['html_input' => 'escape', 'allow_unsafe_links' => false, 'renderer' => ['soft_break' => "<br>\n"]]);
    }

    /** @return array{0: string, 1: string} */
    public function getBadgeAttribute(): array
    {
        return config('knowledge.statuses')[$this->status];
    }

    public function getIconAttribute(): string
    {
        return $this->kind === 'file' && ! $this->current?->is_image ? 'file' : config('knowledge.kinds')[$this->kind][1];
    }

    public function activityUrl(): string
    {
        return route('admin.knowledge.show', $this->id, false);
    }
}
