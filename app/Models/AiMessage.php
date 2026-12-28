<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AiMessage extends Model
{
    public const UPDATED_AT = null;

    protected $guarded = [];

    protected $casts = ['content' => 'encrypted', 'look' => 'encrypted:array'];
}
