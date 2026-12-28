<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\HtmlString;
use Illuminate\Support\Str;

/** Turns the builder's blocks into HTML that email programs understand: tables, inline styles, no scripts. */
class EmailDesign
{
    /* ── Checking what comes from the builder ── */

    /** Keeps only known blocks and values, so nothing typed into the builder can become unexpected HTML. */
    public static function clean(array $design): array
    {
        $sections = [];
        $total = 0;
        foreach (array_slice(array_values((array) ($design['sections'] ?? [])), 0, 60) as $s) {
            if (! is_array($s)) {
                continue;
            }
            $layout = isset(config('email.layouts')[$s['layout'] ?? '']) ? (string) $s['layout'] : '1';
            $columns = [];
            foreach (array_keys(config('email.layouts')[$layout]) as $i) {
                $columns[$i] = [];
                foreach ((array) ($s['columns'][$i] ?? []) as $b) {
                    if (is_array($b) && ($type = config('email.blocks')[$b['type'] ?? ''] ?? null) && ++$total <= 300) {
                        $columns[$i][] = ['id' => self::id($b['id'] ?? null), 'type' => $b['type']] + self::values($type[2], $b);
                    }
                }
            }
            $sections[] = ['id' => self::id($s['id'] ?? null), 'layout' => $layout] + self::values(config('email.section'), $s) + ['columns' => $columns];
        }

        return ['style' => self::values(config('email.style'), (array) ($design['style'] ?? [])), 'sections' => $sections];
    }

    private static function id(mixed $id): string
    {
        return is_string($id) && preg_match('/^[a-z0-9]{4,20}$/', $id) ? $id : Str::lower(Str::random(8));
    }

    private static function values(array $fields, array $given): array
    {
        $out = [];
        foreach ($fields as $key => $f) {
            [, $type, $start] = $f;
            $v = $given[$key] ?? $start;
            $v = is_scalar($v) ? $v : $start;
            $out[$key] = match ($type) {
                'px'    => is_numeric($v) ? max($f[3], min($f[4], (int) round((float) $v))) : $start,
                'color' => preg_match('/^#[0-9a-f]{6}$/i', (string) $v) ? strtolower($v) : ($v === '' ? '' : $start),
                'pick'  => array_key_exists((string) $v, $f[3]) ? (string) $v : $start,
                'url'   => self::link((string) $v),
                'image' => preg_match('~^https?://[^\s"\'<>()\\\\]{4,900}$~i', (string) $v) ? (string) $v : '',
                'html'  => self::safeHtml(mb_substr((string) $v, 0, 60000)),
                'area'  => mb_substr((string) $v, 0, 20000),
                default => mb_substr(trim(preg_replace('/\s+/u', ' ', (string) $v)), 0, 300),
            };
        }

        return $out;
    }

    /** A web, email or phone address, or nothing. */
    private static function link(string $url): string
    {
        $url = trim($url);

        return preg_match('~^(https?://[^\s"\'<>]{3,900}|mailto:[^\s"\'<>]{3,300}|tel:[+\d\s()-]{3,40})$~i', $url) ? $url : '';
    }

    /** Email programs remove these anyway, and our own preview must never run them. */
    public static function safeHtml(string $html): string
    {
        do {
            $before = $html;
            $html = preg_replace(['~<(script|iframe|object|applet|form|noscript|svg|math)\b[^>]*>.*?</\1\s*>~is', '~</?(script|iframe|object|embed|applet|form|input|button|textarea|select|base|link|noscript|svg|math)\b[^>]*>~i', '~<meta\b[^>]*http-equiv[^>]*>~i', '~[\s/"\']on[a-z]+\s*=\s*("[^"]*"|\'[^\']*\'|[^\s>]+)~i', '~(href|src|action|background)\s*=\s*(["\']?)\s*(javascript|vbscript|data:text)[^"\'>\s]*~i'], ['', '', '', ' ', '$1=$2#'], $html) ?? '';
        } while ($html !== $before);

        return $html;
    }

    /* ── Fields such as {{first_name|there}} ── */

    /** @param array<string, string|HtmlString|null> $vars */
    public static function fill(string $text, array $vars, bool $html = true): string
    {
        return preg_replace_callback('/\{\{\s*([a-z_]+)\s*(?:\|([^{}]*))?\}\}/', function ($m) use ($vars, $html) {
            $v = $vars[$m[1]] ?? null;
            if ($v instanceof HtmlString) {
                return (string) $v;
            }
            // The words after | come from the template, which is already HTML here
            return $v === null || $v === '' ? trim($m[2] ?? '') : ($html ? e($v) : (string) $v);
        }, $text);
    }

    /* ── HTML ── */

    private const FALLBACK = ['Georgia' => 'serif', 'Times New Roman' => 'serif', 'Courier New' => 'monospace'];

    private static function font(string $font): string
    {
        return "font-family:'".$font."',".(self::FALLBACK[$font] ?? 'Arial,Helvetica,sans-serif').';';
    }

    /** $edit adds marks that the builder uses to find each block. */
    public static function html(array $design, ?string $preheader = null, bool $edit = false): string
    {
        $d = self::clean($design);
        $st = $d['style'];
        $w = $st['width'];
        $body = '';
        foreach ($d['sections'] as $s) {
            $body .= self::section($s, $st, $edit);
        }
        if (! $edit && ! self::hasUnsubscribe($body)) {
            $body .= self::unsubscribeRow();
        }
        $look = 'background-color:'.($st['panel'] ?: '#ffffff').';border-radius:'.$st['radius'].'px;';

        return self::page(
            '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background-color:'.($st['bg'] ?: '#ffffff').'" bgcolor="'.($st['bg'] ?: '#ffffff').'"><tr><td align="center" style="padding:24px 12px">'
            .'<!--[if mso]><table role="presentation" width="'.$w.'" cellpadding="0" cellspacing="0" border="0"><tr><td><![endif]-->'
            .'<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:'.$w.'px;'.$look.'overflow:hidden">'.$body.'</table>'
            .'<!--[if mso]></td></tr></table><![endif]--></td></tr></table>',
            self::font($st['font']).'font-size:'.$st['size'].'px;line-height:1.6;color:'.($st['text'] ?: '#333333').';background-color:'.($st['bg'] ?: '#ffffff'), $preheader
        );
    }

    private static function page(string $body, string $style, ?string $preheader): string
    {
        $pre = self::preheader($preheader);

        return '<!DOCTYPE html><html lang="en" xmlns:o="urn:schemas-microsoft-com:office:office"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="x-apple-disable-message-reformatting"><title></title>'
            .'<!--[if mso]><xml><o:OfficeDocumentSettings><o:PixelsPerInch>96</o:PixelsPerInch></o:OfficeDocumentSettings></xml><![endif]-->'
            .'<style>body{margin:0;padding:0;-webkit-text-size-adjust:100%}table{border-collapse:separate}img{border:0;display:block;max-width:100%}@media only screen and (max-width:620px){.sk-col{display:block!important;width:100%!important;box-sizing:border-box}.sk-side{padding-left:20px!important;padding-right:20px!important}.sk-big{font-size:26px!important}}</style>'
            .'</head><body style="margin:0;padding:0;'.$style.'">'.$pre.$body.'</body></html>';
    }

    /** The words an inbox shows after the subject; invisible in the email itself. */
    private static function preheader(?string $preheader): string
    {
        return trim((string) $preheader) !== '' ? '<div style="display:none;max-height:0;overflow:hidden;mso-hide:all;font-size:1px;line-height:1px;opacity:0">'.e($preheader).str_repeat('&#847;&zwnj;&nbsp;', 40).'</div>' : '';
    }

    private static function hasUnsubscribe(string $html): bool
    {
        return (bool) preg_match('/\{\{\s*unsubscribe\s*\}\}/', $html);
    }

    /** Filled in for campaigns; empty for emails to clients about their own business. */
    private static function unsubscribeRow(): string
    {
        return '<tr><td align="center" style="padding:0 32px 24px;font-size:13px;line-height:1.6;color:#6b6785">{{unsubscribe}}</td></tr>';
    }

    /** A template written as HTML. It gets the same safety rules and the unsubscribe line. */
    public static function ownHtml(string $html, ?string $preheader = null): string
    {
        $html = self::safeHtml($html);
        $foot = self::hasUnsubscribe($html) ? '' : '<div style="padding:16px;text-align:center;font-size:13px;line-height:1.6;color:#6b6785">{{unsubscribe}}</div>';
        if (! preg_match('/<body\b/i', $html)) {
            return self::page($html.$foot, 'font-family:Arial,Helvetica,sans-serif;font-size:16px;line-height:1.6;color:#333333', $preheader);
        }

        if ($pre = self::preheader($preheader)) {
            $html = preg_replace('~<body\b[^>]*>~i', '$0'.addcslashes($pre, '\\$'), $html, 1);
        }

        return preg_match('~</body>~i', $html) ? preg_replace('~</body>~i', addcslashes($foot, '\\$').'</body>', $html, 1) : $html.$foot;
    }

    private static function section(array $s, array $st, bool $edit): string
    {
        $style = ($s['bg'] ? 'background-color:'.$s['bg'].';' : '').($s['image'] ? "background-image:url('".e($s['image'])."');background-size:cover;background-position:center;" : '')
            .($s['border'] && $s['line'] ? 'border:'.$s['line'].'px solid '.$s['border'].';' : '').'padding:'.$s['pad'].'px '.$s['side'].'px;';
        $attr = ($s['bg'] ? ' bgcolor="'.$s['bg'].'"' : '').($s['image'] ? ' background="'.e($s['image']).'"' : '').($edit ? ' data-s="'.$s['id'].'"' : '');
        $widths = config('email.layouts')[$s['layout']];
        $cells = '';
        $inner = $st['width'] - 2 * $s['side'];
        foreach ($widths as $i => $share) {
            $blocks = implode('', array_map(fn ($b) => self::block($b, $st, (int) round($inner * $share / 100) - (count($widths) > 1 ? 16 : 0), $edit), $s['columns'][$i]));
            if ($edit && $blocks === '') {
                $blocks = '<tr><td class="sk-empty">Drop a block here</td></tr>';
            }
            $table = '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">'.$blocks.'</table>';
            $cells .= '<td class="sk-col" width="'.$share.'%" valign="top" style="width:'.$share.'%;'.(count($widths) > 1 ? 'padding:0 8px;' : '').'"'.($edit ? ' data-c="'.$s['id'].'-'.$i.'"' : '').'>'.$table.'</td>';
        }

        return '<tr><td class="sk-side" style="'.$style.'"'.$attr.'><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr>'.$cells.'</tr></table></td></tr>';
    }

    private static function block(array $b, array $st, int $room, bool $edit): string
    {
        $align = $b['align'] ?? 'left';
        $font = ! empty($b['font']) ? self::font($b['font']) : '';
        $color = fn (string $key, string $else) => ($b[$key] ?? '') ?: $else;
        $wrap = fn (string $html, ?string $url) => $url ? '<a href="'.e($url).'" style="text-decoration:none">'.$html.'</a>' : $html;
        $pic = function (string $src, string $alt, int $width, int $radius = 0) use ($align) {
            $side = ['left' => '0', 'center' => '0 auto', 'right' => '0 0 0 auto'][$align];

            return '<img src="'.e($src).'" alt="'.e($alt).'" width="'.$width.'" style="display:block;width:100%;max-width:'.$width.'px;height:auto;margin:'.$side.';border:0;'.($radius ? "border-radius:{$radius}px" : '').'">';
        };
        $html = match ($b['type']) {
            'logo' => $wrap(($logo = Setting::get('site_logo')) ? $pic(asset($logo), '{{our_name}}', $b['width']) : '<span style="font-size:22px;font-weight:bold;letter-spacing:1px;color:'.($st['head'] ?: '#2c2464').'">{{our_name}}</span>', $b['url']),
            'heading' => '<h1 class="'.($b['size'] > 26 ? 'sk-big' : '').'" style="margin:0;'.$font.'font-size:'.$b['size'].'px;line-height:1.25;font-weight:bold;color:'.$color('color', $st['head'] ?: '#222222').'">'.e($b['text']).'</h1>',
            'text' => '<div style="'.$font.($b['size'] >= 10 ? 'font-size:'.$b['size'].'px;' : '').($b['color'] ? 'color:'.$b['color'].';' : '').'">'.self::markdown($b['text'], $st).'</div>',
            'image' => $b['src'] ? $wrap($pic($b['src'], $b['alt'], (int) round($room * $b['width'] / 100), $b['radius']), $b['url']) : ($edit ? '<div class="sk-hint">Choose a picture</div>' : ''),
            'banner' => self::banner($b, $st),
            'button' => $b['label'] !== '' && ($b['url'] || $edit) ? self::button($b['label'], $b['url'] ?: '#', $color('bg', $st['accent'] ?: '#6756e8'), $color('color', '#ffffff'), $b['radius'], $align) : '',
            'divider' => '<div style="border-top:'.$b['line'].'px solid '.$color('color', '#dddddd').';font-size:0;line-height:0">&nbsp;</div>',
            'spacer' => '<div style="height:'.$b['height'].'px;line-height:'.$b['height'].'px;font-size:0">&nbsp;</div>',
            'social' => self::social($b['size'], $align) ?: ($edit ? '<div class="sk-hint">Add your social links in General Settings</div>' : ''),
            'footer' => '<div style="font-size:13px;line-height:1.6;color:'.$color('color', '#6b6785').'">'.self::markdown($b['text'], $st, '6px').($edit ? '' : '<div>{{unsubscribe}}</div>').'</div>',
            'details' => $edit ? '<div class="sk-hint">Amounts, dates and payment details appear here</div>' : '{{details}}',
            'message' => $edit ? '<div class="sk-hint">The message you write appears here</div>' : '{{message}}',
            'html' => $b['html'],
        };
        if ($html === '') {
            return '';
        }

        return '<tr><td align="'.$align.'" style="padding:'.($b['pad'] ?? 0).'px 0;text-align:'.$align.'"'.($edit ? ' data-b="'.$b['id'].'"' : '').'>'.$html.'</td></tr>';
    }

    private static function button(string $label, string $url, string $bg, string $color, int $radius, string $align): string
    {
        return '<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="'.$align.'" style="'.($align === 'center' ? 'margin:0 auto' : '').'"><tr><td bgcolor="'.$bg.'" style="background-color:'.$bg.';border-radius:'.$radius.'px"><a href="'.e($url).'" style="display:inline-block;padding:13px 28px;font-size:16px;line-height:1.3;font-weight:bold;color:'.$color.';text-decoration:none;border-radius:'.$radius.'px">'.e($label).'</a></td></tr></table>';
    }

    private static function banner(array $b, array $st): string
    {
        $bg = $b['bg'] ?: '#2c2464';
        $color = $b['color'] ?: '#ffffff';

        return '<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0"><tr><td align="'.$b['align'].'" bgcolor="'.$bg.'"'.($b['image'] ? ' background="'.e($b['image']).'"' : '').' style="background-color:'.$bg.';'.($b['image'] ? "background-image:url('".e($b['image'])."');background-size:cover;background-position:center;" : '').'padding:'.$b['inner'].'px 28px;border-radius:'.min(24, $st['radius']).'px;color:'.$color.';text-align:'.$b['align'].'">'
            .($b['title'] !== '' ? '<div class="sk-big" style="font-size:30px;line-height:1.25;font-weight:bold;color:'.$color.'">'.e($b['title']).'</div>' : '')
            .($b['text'] !== '' ? '<div style="margin-top:10px;color:'.$color.'">'.e($b['text']).'</div>' : '')
            .($b['label'] !== '' && $b['url'] ? '<div style="height:20px;line-height:20px;font-size:0">&nbsp;</div>'.self::button($b['label'], $b['url'], $color, $bg, 24, $b['align']) : '')
            .'</td></tr></table>';
    }

    /** @return array<string, string> network => address, from General Settings */
    public static function socials(): array
    {
        $out = [];
        foreach (['instagram', 'linkedin', 'youtube', 'twitter', 'pinterest', 'whatsapp'] as $n) {
            $v = trim((string) Setting::get('social_'.$n));
            if ($v !== '' && $n === 'whatsapp' && ! str_starts_with($v, 'http')) {
                $v = 'https://wa.me/'.preg_replace('/\D/', '', $v);
            }
            if ($v = self::link($v)) {
                $out[$n] = $v;
            }
        }

        return $out;
    }

    private static function social(int $size, string $align): string
    {
        $names = ['twitter' => 'X', 'linkedin' => 'LinkedIn', 'youtube' => 'YouTube', 'whatsapp' => 'WhatsApp'];
        $cells = '';
        foreach (self::socials() as $n => $url) {
            $cells .= '<td style="padding:0 5px"><a href="'.e($url).'"><img src="'.e(asset("img/email/$n.png")).'" alt="'.($names[$n] ?? ucfirst($n)).'" width="'.$size.'" height="'.$size.'" style="display:block;border:0"></a></td>';
        }

        return $cells ? '<table role="presentation" cellpadding="0" cellspacing="0" border="0" align="'.$align.'" style="'.($align === 'center' ? 'margin:0 auto' : '').'"><tr>'.$cells.'</tr></table>' : '';
    }

    /** Text with **bold**, lists and links. Raw HTML is dropped; styles go inline because email programs need that. */
    public static function markdown(string $text, array $st = [], string $gap = '14px'): string
    {
        // One line break stays one, as people expect from an email
        $html = Str::markdown(preg_replace('/(?<!\n)\n(?!\n)(?!\s*([-*+]|\d+\.)\s)/', "  \n", str_replace("\r", '', $text)), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
        $accent = ($st['accent'] ?? '') ?: '#6756e8';
        $head = ($st['head'] ?? '') ?: '#2c2464';
        $html = preg_replace(['~<p>~', '~<(ul|ol)( start="\d+")?>~', '~<li>~', '~<a ~', '~<h[1-6]>~', '~</h[1-6]>~'], ["<p style=\"margin:0 0 $gap\">", "<$1$2 style=\"margin:0 0 $gap;padding-left:22px\">", '<li style="margin:0 0 6px">', "<a style=\"color:$accent;text-decoration:underline\" ", "<h2 style=\"margin:0 0 10px;font-size:20px;line-height:1.3;color:$head\">", '</h2>'], $html);

        $html = trim($html);
        $last = strrpos($html, "<p style=\"margin:0 0 $gap\">");

        return $last !== false && str_ends_with($html, "</p>") ? substr_replace($html, "<p style=\"margin:0\">", $last, strlen("<p style=\"margin:0 0 $gap\">")) : $html;
    }

    /** The same content for people who read plain text. */
    public static function text(string $html): string
    {
        $t = preg_replace(['~<(style|head|title)\b.*?</\1>~is', '~<!--.*?-->~s', '~<div style="display:none.*?</div>~s'], '', $html);
        $t = preg_replace_callback('~<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>~is', function ($m) {
            $label = trim(strip_tags($m[2]));

            return $label === '' ? '' : ($label === $m[1] ? $label : $label.' ('.$m[1].')');
        }, $t);
        $t = preg_replace(['~<li\b[^>]*>~i', '~<br\s*/?>~i', '~</(p|h[1-6]|li|tr|div|ul|ol)>~i', '~</td>~i'], ['- ', "\n", "\n", ' '], $t);
        $t = html_entity_decode(strip_tags($t), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace(['/[ \t\x{A0}\x{34F}\x{200C}]+/u', '/ *\n */', '/\n{3,}/'], [' ', "\n", "\n\n"], $t));
    }

    /* ── Start designs ── */

    /** The blocks of a template that comes with the system. */
    public static function starter(array $s): array
    {
        $b = fn (string $type, array $over = []) => ['type' => $type] + $over;
        $main = array_values(array_filter([
            ($s['head'] ?? '') !== '' ? $b('heading', ['text' => $s['head']]) : null,
            ($s['text'] ?? '') !== '' ? $b('text', ['text' => $s['text']]) : null,
            ...array_map(fn ($type) => $b($type), $s['blocks'] ?? []),
            isset($s['after']) ? $b('text', ['text' => $s['after']]) : null,
        ]));
        $one = fn (array $blocks, array $over = []) => ['layout' => '1', 'columns' => [$blocks]] + $over;

        return self::clean(['sections' => [$one([$b('logo')], ['pad' => 24]), $one($main, ['pad' => 16]), $one([$b('footer')], ['pad' => 24])]]);
    }
}
