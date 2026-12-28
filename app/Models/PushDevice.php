<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A phone or browser that shows notifications. */
class PushDevice extends Model
{
    protected $guarded = [];

    protected $casts = ['last_ok_at' => 'datetime'];

    protected $hidden = ['endpoint'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
