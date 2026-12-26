<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrustItem extends Model
{
    protected $fillable = ['trust_group_id', 'name', 'subtitle', 'logo', 'url', 'is_published', 'sort_order'];

    protected $casts = ['is_published' => 'boolean'];
}
