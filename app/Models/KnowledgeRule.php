<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeRule extends Model
{
    protected $fillable = ['folder_id', 'item_id', 'role_id', 'user_id', 'actions', 'created_by'];

    protected $casts = ['actions' => 'array'];

    public function role()
    {
        return $this->belongsTo(Role::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function folder()
    {
        return $this->belongsTo(KnowledgeFolder::class);
    }

    public function item()
    {
        return $this->belongsTo(KnowledgeItem::class);
    }

    /** For the audit log */
    public function getLabelAttribute(): string
    {
        return ($this->role?->name ?? $this->user?->name ?? 'Removed').' in '.($this->folder?->name ?? $this->item?->title ?? 'the whole library');
    }
}
