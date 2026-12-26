<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\HtmlString;

/** Section headings: defaults in config/headings.php, edits saved from Admin > Section Headings. */
class Headings
{
    private static ?array $saved = null;

    public static function saved(): array
    {
        return self::$saved ??= json_decode((string) Setting::get('section_headings', ''), true) ?: [];
    }

    public static function save(array $headings): void
    {
        Setting::set('section_headings', json_encode($headings, JSON_UNESCAPED_UNICODE));
        self::$saved = null;
    }

    public static function forget(): void
    {
        self::$saved = null;
    }

    public static function defaults(string $key): array
    {
        foreach (config('headings') as $group) {
            if (isset($group[$key])) {
                return $group[$key];
            }
        }

        return [$key, null, []];
    }

    /** $fallback is used by headings whose normal text is edited elsewhere, such as About. */
    public static function html(string $key, ?string $fallback = null): HtmlString
    {
        $parts = self::saved()[$key]['parts'] ?? null ?: self::defaults($key)[2];
        if (! $parts) {
            return new HtmlString(e($fallback));
        }

        $html = '';
        foreach ($parts as [$text, $color]) {
            $html .= match (true) {
                $color === 'accent' => '<span class="g">'.e($text).'</span>',
                (bool) preg_match('/^#[0-9a-f]{6}$/i', (string) $color) => '<span class="hc" style="color:'.$color.'">'.e($text).'</span>',
                default => e($text),
            };
        }

        return new HtmlString($html);
    }

    public static function tag(string $key, ?string $fallback = null): string
    {
        return (string) (self::saved()[$key]['tag'] ?? $fallback ?? self::defaults($key)[1]);
    }
}
