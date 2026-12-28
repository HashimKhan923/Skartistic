<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One paid call to the AI service. Stays when the conversation is deleted. */
class AiUsage extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'ai_usages';

    protected $guarded = [];

    protected $casts = ['question' => 'boolean', 'cost' => 'float'];
}
