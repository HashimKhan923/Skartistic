<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Technology extends Model
{
    protected $fillable = ['name', 'logo'];

    /** "Node.js", "node js" and "NodeJS" all share one logo. */
    public static function key(string $name): string
    {
        return preg_replace('/[^a-z0-9+#]/', '', strtolower($name));
    }

    /** Normalised name => logo path. */
    public static function logos(): array
    {
        return static::all()->mapWithKeys(fn ($tech) => [static::key($tech->name) => $tech->logo])->all();
    }
}
