<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class KnowledgeFolder extends Model
{
    protected $fillable = ['parent_id', 'name', 'description', 'restricted', 'position'];

    protected $casts = ['restricted' => 'boolean'];

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    public function items()
    {
        return $this->hasMany(KnowledgeItem::class, 'folder_id');
    }
}
