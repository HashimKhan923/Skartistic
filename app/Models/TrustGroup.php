<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class TrustGroup extends Model
{
    protected $fillable = ['title', 'icon', 'sort_order'];

    public function items()
    {
        return $this->hasMany(TrustItem::class)->orderBy('sort_order')->orderBy('id');
    }
}
