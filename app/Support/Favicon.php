<?php

namespace App\Support;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Turns one uploaded logo into tab-sized icons. Raster logos are trimmed, centred on a
 * transparent square and scaled down smoothly, so they stay sharp and are never stretched.
 */
class Favicon
{
    private const SIZES = [32, 48, 180, 192];

    /** @return array<string, string> size (or "any") => public disk path */
    public static function make(UploadedFile $file): array
    {
        $dir = 'favicon/'.now()->format('YmdHis');
        $ext = strtolower($file->getClientOriginalExtension());
        if (in_array($ext, ['svg', 'ico'])) {
            return ['any' => Uploads::store($file, $dir, 'site_favicon')];
        }

        $src = @imagecreatefromstring($file->getContent());
        if (! $src) {
            throw \Illuminate\Validation\ValidationException::withMessages(['site_favicon' => 'This image could not be read. Export it again as a PNG.']);
        }
        imagepalettetotruecolor($src);
        [$x, $y, $w, $h] = self::bounds($src);
        $side = max($w, $h);
        $icons = [];
        foreach (self::SIZES as $size) {
            $icon = imagecreatetruecolor($size, $size);
            imagealphablending($icon, false);
            imagesavealpha($icon, true);
            imagefill($icon, 0, 0, imagecolorallocatealpha($icon, 0, 0, 0, 127));
            $dw = max(1, (int) round($w / $side * $size));
            $dh = max(1, (int) round($h / $side * $size));
            imagecopyresampled($icon, $src, intdiv($size - $dw, 2), intdiv($size - $dh, 2), $x, $y, $dw, $dh, $w, $h);
            ob_start();
            imagepng($icon, null, 9);
            Storage::disk('public')->put($icons[(string) $size] = "$dir/$size.png", ob_get_clean());
        }

        return $icons;
    }

    /** The logo without its transparent margins. */
    private static function bounds(\GdImage $img): array
    {
        $w = imagesx($img);
        $h = imagesy($img);
        $step = max(1, intdiv(max($w, $h), 400));
        [$x1, $y1, $x2, $y2] = [$w, $h, -1, -1];
        for ($y = 0; $y < $h; $y += $step) {
            for ($x = 0; $x < $w; $x += $step) {
                if (((imagecolorat($img, $x, $y) >> 24) & 0x7F) < 110) {
                    $x1 = min($x1, $x); $x2 = max($x2, $x); $y1 = min($y1, $y); $y2 = max($y2, $y);
                }
            }
        }
        if ($x2 < 0) {
            return [0, 0, $w, $h];
        }
        $x1 = max(0, $x1 - $step);
        $y1 = max(0, $y1 - $step);

        return [$x1, $y1, min($w, $x2 + $step + 1) - $x1, min($h, $y2 + $step + 1) - $y1];
    }

    public static function delete(array $icons): void
    {
        foreach ($icons as $path) {
            Uploads::delete($path);
        }
    }

    public static function current(): array
    {
        try {
            return json_decode((string) \App\Models\Setting::get('site_favicon', ''), true) ?: [];
        } catch (\Throwable) {
            return []; // error pages must render without a database
        }
    }
}
