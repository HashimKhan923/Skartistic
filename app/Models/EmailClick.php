<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EmailClick extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['message_id', 'url'];
}
