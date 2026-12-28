<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/** Image uploads on the public disk. */
class Uploads
{
    public const LOGO_RULE = 'file|mimes:png,jpg,jpeg,webp,svg|max:4096';

    public static function store(UploadedFile $file, string $folder, string $field = 'logo'): string
    {
        self::plain($file, $field);

        return $file->store($folder, 'public');
    }

    /** Refuses a drawing that could run something. */
    public static function plain(UploadedFile $file, string $field): void
    {
        // An SVG opened directly can run scripts, so only plain drawings are accepted
        if (strtolower($file->getClientOriginalExtension()) === 'svg' || str_contains((string) $file->getMimeType(), 'svg')) {
            if (preg_match('~<script|<foreignObject|<!ENTITY|[\s"\'/]on\w+\s*=|(java|vb)script\s*:|&#~i', $file->getContent())) {
                throw ValidationException::withMessages([$field => 'This SVG contains scripts. Export it again as a plain SVG or use a PNG.']);
            }
        }
    }

    public static function delete(?string $path): void
    {
        if ($path) {
            Storage::disk('public')->delete($path);
        }
    }

    /**
     * Width / height for a set of photos' shared frame: the tallest photo's shape,
     * so every photo fits whole and the cards still line up.
     */
    public static function frameRatio(iterable $paths, float $default = 0.8): float
    {
        $ratios = [];
        foreach ($paths as $path) {
            $size = $path ? @getimagesize(Storage::disk('public')->path($path)) : false;
            if ($size && $size[1]) {
                $ratios[] = $size[0] / $size[1];
            }
        }

        return $ratios ? round(min(1.4, max(0.5, min($ratios))), 4) : $default;
    }
}
