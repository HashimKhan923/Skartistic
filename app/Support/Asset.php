<?php

namespace App\Support;

/** Address of a file in public/ that changes when the file does, so browsers never keep a stale copy. */
class Asset
{
    public static function url(string $path): string
    {
        return asset($path).'?v='.(@filemtime(public_path($path)) ?: '1');
    }
}
