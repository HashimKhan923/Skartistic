<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Blog posts are often pasted as plain text, which a browser collapses into one block.
 * Plain text becomes real paragraphs, headings and lists; posts already written in HTML pass through.
 */
class Article
{
    /** @return array{html: string, toc: array<int, array{id: string, text: string}>} */
    public static function render(?string $content, string $title = ''): array
    {
        $content = trim((string) $content);
        $html = preg_match('~<(p|h[1-6]|ul|ol|div|br|blockquote|table|section|figure)\b~i', $content) ? $content : self::fromText($content, $title);

        return self::withAnchors($html);
    }

    private static function fromText(string $text, string $title): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $html = '';
        $list = [];
        $flush = function () use (&$html, &$list) {
            if ($list) {
                $html .= '<ul><li>'.implode('</li><li>', $list).'</li></ul>';
                $list = [];
            }
        };

        $blocks = preg_split('/\n\s*\n/', $text, -1, PREG_SPLIT_NO_EMPTY);
        foreach ($blocks as $i => $block) {
            $lines = array_values(array_filter(array_map('trim', explode("\n", $block)), 'strlen'));
            $isLast = $i === count($blocks) - 1;

            foreach ($lines as $n => $line) {
                if (preg_match('/^[•\-–*]\s+(.+)$/u', $line, $m)) {
                    $list[] = self::inline($m[1]);
                    continue;
                }
                $flush();
                if ($i === 0 && $n === 0 && $title !== '' && Str::slug($line) === Str::slug($title)) {
                    continue; // the page already shows the title
                }
                if (self::isHeading($line, count($lines) === 1 || $n === 0) && ! ($isLast && $n === count($lines) - 1)) {
                    $html .= '<h2>'.self::inline($line).'</h2>';
                } else {
                    $html .= '<p>'.self::inline($line).'</p>';
                }
            }
        }
        $flush();

        return $html;
    }

    /** Short, no closing punctuation: "2. Billboard Design", "Our Role". */
    private static function isHeading(string $line, bool $leadsBlock): bool
    {
        return $leadsBlock
            && mb_strlen(strip_tags($line)) <= 90
            && str_word_count(strip_tags($line)) <= 12
            && ! preg_match('/[.!,;:"”]$/u', strip_tags($line));
    }

    /** Keeps the simple inline tags an editor may have typed and escapes everything else. */
    private static function inline(string $line): string
    {
        $safe = e(html_entity_decode($line, ENT_QUOTES | ENT_HTML5));

        return preg_replace('~&lt;(/?)(strong|b|em|i|u|code)&gt;~i', '<$1$2>', $safe);
    }

    private static function withAnchors(string $html): array
    {
        $toc = [];
        $html = preg_replace_callback('~<h2(?![^>]*\bid=)([^>]*)>(.*?)</h2>~is', function ($m) use (&$toc) {
            $text = trim(html_entity_decode(strip_tags($m[2])));
            $id = 's-'.(count($toc) + 1).'-'.Str::slug(Str::limit($text, 40, ''));
            $toc[] = ['id' => $id, 'text' => $text];

            return '<h2 id="'.$id.'"'.$m[1].'>'.$m[2].'</h2>';
        }, $html);
        // Wide tables scroll inside their own box instead of pushing the page sideways
        $html = preg_replace('~<table\b.*?</table>~is', '<div class="table-scroll">$0</div>', $html);

        return ['html' => $html, 'toc' => $toc];
    }
}
