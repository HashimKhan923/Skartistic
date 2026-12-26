<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Announcement extends Model
{
    protected $fillable = ['message', 'link_text', 'link_url', 'bg_color', 'text_color', 'link_color', 'align', 'is_dismissible', 'is_published', 'starts_at', 'ends_at', 'sort_order'];

    protected $casts = ['is_dismissible' => 'boolean', 'is_published' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];

    public function scopeLive(Builder $query): void
    {
        $query->where('is_published', true)
            ->where(fn ($q) => $q->whereNull('starts_at')->orWhere('starts_at', '<=', now()))
            ->where(fn ($q) => $q->whereNull('ends_at')->orWhere('ends_at', '>', now()))
            ->orderBy('sort_order')->latest('id');
    }
}
