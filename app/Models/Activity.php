<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Activity extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['subject', 'action', 'title', 'url'];

    public static function log(string $subject, string $action, string $title, ?string $url = null): void
    {
        static::create(['subject' => $subject, 'action' => $action, 'title' => Str::limit($title, 200), 'url' => $url]);
    }
}
