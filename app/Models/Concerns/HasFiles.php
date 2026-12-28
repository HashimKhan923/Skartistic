<?php

namespace App\Models\Concerns;

use App\Models\File;

trait HasFiles
{
    public static function bootHasFiles(): void
    {
        static::deleted(fn ($model) => $model->files()->get()->each->delete());
    }

    public function files()
    {
        return $this->morphMany(File::class, 'subject')->latest('id');
    }
}
