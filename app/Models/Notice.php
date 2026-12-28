<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One notification of one person. */
class Notice extends Model
{
    protected $guarded = [];

    protected $casts = ['at' => 'datetime', 'told_at' => 'datetime', 'read_at' => 'datetime', 'archived_at' => 'datetime', 'closed_at' => 'datetime', 'bell' => 'boolean', 'up' => 'boolean'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
