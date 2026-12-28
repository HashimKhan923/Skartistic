<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Deliverable extends Model
{
    protected $fillable = ['engagement_id', 'title', 'due_date', 'done_at'];

    protected $casts = ['due_date' => 'date', 'done_at' => 'datetime'];
}
