<?php

namespace App\Support;

use Illuminate\Support\Str;

/** Turns a report table into a real Excel or PDF file, without extra packages. */
class Export
{
    private static function cells(array $row): array
    {
        return $row['cells'] ?? $row;
    }

    public static function xlsx(array $report): string
    {
        $x = fn ($v) => htmlspecialchars(preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}]/u', '', (string) $v), ENT_XML1 | ENT_QUOTES);
        $letter = function (int $i) {
            for ($s = ''; $i >= 0; $i = intdiv($i, 26) - 1) {
                $s = chr(65 + $i % 26).$s;
            }

            return $s;
        };
        $sheet = '';
        $n = 0;
        $put = function (array $cells, array $types, string $style = '') use (&$sheet, &$n, $x, $letter) {
            $n++;
            $sheet .= "<row r=\"$n\">";
            foreach (array_values($cells) as $i => $value) {
                if ($value === null || $value === '') {
                    continue;
                }
                $bold = in_array($style, ['head', 'total', 'grand', 'title']);
                $sheet .= is_int($value) || is_float($value)
                    ? '<c r="'.$letter($i).$n.'" s="'.(($types[$i] ?? '') === 'money' ? ($bold ? 3 : 2) : ($bold ? 1 : 0)).'"><v>'.$value.'</v></c>'
                    : '<c r="'.$letter($i).$n.'" s="'.($bold ? 1 : 0).'" t="inlineStr"><is><t xml:space="preserve">'.$x($value).'</t></is></c>';
            }
            $sheet .= '</row>';
        };
        $types = array_column($report['cols'], 1);
        $put([$report['title'].' ('.$report['currency'].')'], [], 'title');
        $put([$report['when']], []);
        $put([''], []);
        $put(array_column($report['cols'], 0), [], 'head');
        foreach ($report['rows'] as $row) {
            $put(self::cells($row), $types, $row['style'] ?? '');
        }
        if ($report['note']) {
            $put([''], []);
            $put([$report['note']], []);
        }
        $cols = implode('', array_map(fn ($i) => '<col min="'.($i + 1).'" max="'.($i + 1).'" width="'.($types[$i] === 'money' ? 17 : ($i ? 22 : 34)).'" customWidth="1"/>', array_keys($types)));
        $ns = 'http://schemas.openxmlformats.org/spreadsheetml/2006/main';
        $rel = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
        $head = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>';

        $file = tempnam(sys_get_temp_dir(), 'xlsx');
        $zip = new \ZipArchive;
        $zip->open($file, \ZipArchive::OVERWRITE);
        $zip->addFromString('[Content_Types].xml', $head.'<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/><Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/></Types>');
        $zip->addFromString('_rels/.rels', $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/officeDocument" Target="xl/workbook.xml"/></Relationships>');
        $zip->addFromString('xl/workbook.xml', $head.'<workbook xmlns="'.$ns.'" xmlns:r="'.$rel.'"><sheets><sheet name="'.$x(Str::limit($report['title'], 28, '')).'" sheetId="1" r:id="rId1"/></sheets></workbook>');
        $zip->addFromString('xl/_rels/workbook.xml.rels', $head.'<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="'.$rel.'/worksheet" Target="worksheets/sheet1.xml"/><Relationship Id="rId2" Type="'.$rel.'/styles" Target="styles.xml"/></Relationships>');
        $zip->addFromString('xl/styles.xml', $head.'<styleSheet xmlns="'.$ns.'"><fonts count="2"><font><sz val="11"/><name val="Calibri"/></font><font><b/><sz val="11"/><name val="Calibri"/></font></fonts><fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills><borders count="1"><border/></borders><cellStyleXfs count="1"><xf/></cellStyleXfs><cellXfs count="4"><xf xfId="0"/><xf xfId="0" fontId="1" applyFont="1"/><xf xfId="0" numFmtId="4" applyNumberFormat="1"/><xf xfId="0" fontId="1" numFmtId="4" applyFont="1" applyNumberFormat="1"/></cellXfs></styleSheet>');
        $zip->addFromString('xl/worksheets/sheet1.xml', $head.'<worksheet xmlns="'.$ns.'"><cols>'.$cols.'</cols><sheetData>'.$sheet.'</sheetData></worksheet>');
        $zip->close();
        $data = file_get_contents($file);
        unlink($file);

        return $data;
    }

    /* Widths of the built-in Helvetica font for characters 32 to 126, in thousandths of the size. */
    private const W = [278, 278, 355, 556, 556, 889, 667, 191, 333, 333, 389, 584, 278, 333, 278, 278, 556, 556, 556, 556, 556, 556, 556, 556, 556, 556, 278, 278, 584, 584, 584, 556, 1015, 667, 667, 722, 722, 667, 611, 778, 722, 278, 500, 667, 556, 833, 722, 778, 667, 778, 722, 667, 611, 722, 667, 944, 667, 667, 611, 278, 278, 278, 469, 556, 333, 556, 556, 500, 556, 556, 278, 556, 556, 222, 222, 500, 222, 833, 556, 556, 556, 556, 333, 500, 278, 556, 500, 722, 500, 500, 500, 334, 260, 334, 584];

    private static function width(string $s, float $size, bool $bold): float
    {
        $w = 0;
        foreach (str_split($s) as $ch) {
            $w += self::W[ord($ch) - 32] ?? 556;
        }

        return $w * $size / 1000 * ($bold && preg_match('/[A-Za-z]/', $s) ? 1.07 : 1);
    }

    public static function pdf(array $report): string
    {
        $wide = count($report['cols']) > 6;
        [$W, $H] = $wide ? [842, 595] : [595, 842];
        $size = count($report['cols']) > 9 ? 6.8 : ($wide ? 7.8 : 9.5);
        $margin = 36;
        $types = array_column($report['cols'], 1);
        $weights = array_map(fn ($i) => $types[$i] === 'money' ? 1.15 : ($i === 0 ? ($wide ? 1.4 : 2.6) : 1), array_keys($types));
        $widths = array_map(fn ($w) => $w / array_sum($weights) * ($W - 2 * $margin), $weights);
        $plain = fn ($v) => str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], $v);
        $ascii = fn ($v) => preg_replace('/[^\x20-\x7E]/', '?', Str::ascii((string) $v));
        $pages = [];
        $page = '';
        $y = 0;
        $text = function (string $s, float $x, float $y, float $size, bool $bold = false, string $color = '0.17 0.14 0.39') use (&$page, $plain) {
            $page .= "BT $color rg /F".($bold ? 2 : 1)." $size Tf ".round($x, 2).' '.round($y, 2).' Td ('.$plain($s).") Tj ET\n";
        };
        $wrap = function (string $s, float $max, float $size, bool $bold): array {
            $lines = [''];
            foreach (explode(' ', $s) as $word) {
                while (self::width($word, $size, $bold) > $max) { // one very long word is cut into pieces
                    for ($cut = strlen($word); $cut > 1 && self::width(substr($word, 0, $cut), $size, $bold) > $max; $cut--);
                    $lines[] = substr($word, 0, $cut);
                    $lines[] = '';
                    $word = substr($word, $cut);
                }
                $try = trim(end($lines).' '.$word);
                self::width($try, $size, $bold) > $max ? $lines[] = $word : $lines[count($lines) - 1] = $try;
            }

            return array_values(array_filter($lines, fn ($l) => $l !== '')) ?: [''];
        };
        $row = function (array $cells, string $style) use (&$page, &$y, $size, $widths, $types, $margin, $W, $text, $wrap, $ascii) {
            $bold = $style !== '';
            $cols = [];
            foreach (array_values($cells) as $i => $v) {
                $v = $types[$i] === 'money' && is_numeric($v) && ! is_string($v) ? number_format($v, 2) : $ascii($v);
                $cols[$i] = $wrap($v, $widths[$i] - 8, $size, $bold);
            }
            $h = max(array_map('count', $cols)) * $size * 1.3 + $size * .8;
            if ($page && $y - $h < 48) {
                return false;
            }
            if (in_array($style, ['cols', 'grand'])) {
                $page .= ($style === 'cols' ? '0.92 0.91 0.99' : '0.95 0.94 1')." rg $margin ".round($y - $h, 2).' '.($W - 2 * $margin).' '.round($h, 2)." re f\n";
            }
            $x = $margin;
            foreach ($cols as $i => $lines) {
                foreach ($lines as $n => $line) {
                    $right = in_array($types[$i], ['money', 'number']);
                    $text($line, $right ? $x + $widths[$i] - 4 - self::width($line, $size, $bold) : $x + 4, $y - $size * 1.3 * ($n + 1), $size, $bold);
                }
                $x += $widths[$i];
            }
            $y -= $h;
            $page .= '0.88 0.87 0.95 RG 0.5 w '.$margin.' '.round($y, 2).' m '.($W - $margin).' '.round($y, 2)." l S\n";

            return true;
        };
        $open = function (bool $first) use (&$page, &$y, $H, $margin, $report, $text, $row, $ascii, $size) {
            $page = '';
            $y = $H - $margin - 16;
            $text($ascii($report['company'] ?? ''), $margin, $y, 10, true, '0.4 0.34 0.91');
            if ($first) {
                $y -= 24;
                $text($ascii($report['title']), $margin, $y, 18, true);
                $y -= 16;
                $text($ascii($report['when'].'  |  Amounts in '.$report['currency']), $margin, $y, 9.5, false, '0.4 0.38 0.55');
            }
            $y -= 14;
            $row(array_column($report['cols'], 0), 'cols');
        };
        $open(true);
        foreach ($report['rows'] ?: [['Nothing recorded for this report.'] + array_fill(0, count($types), '')] as $r) {
            if (! $row(self::cells($r), $r['style'] ?? '')) {
                $pages[] = $page;
                $open(false);
                $row(self::cells($r), $r['style'] ?? '');
            }
        }
        if ($report['note']) {
            $lines = $wrap($ascii($report['note']), $W - 2 * $margin, 8.5, false);
            if ($y - 14 - count($lines) * 12 < 40) {
                $pages[] = $page;
                $open(false);
            }
            foreach ($lines as $i => $line) {
                $text($line, $margin, $y - 18 - $i * 12, 8.5, false, '0.4 0.38 0.55');
            }
        }
        $pages[] = $page;

        // Objects: 1 catalog, 2 page list, 3 and 4 fonts, then a page and its content each
        $objects = [1 => '<< /Type /Catalog /Pages 2 0 R >>', 3 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>', 4 => '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>'];
        $kids = [];
        foreach ($pages as $i => $page) {
            $text('Page '.($i + 1).' of '.count($pages).'  |  Made '.now()->format('j M Y, H:i'), $margin, 24, 8, false, '0.4 0.38 0.55');
            $id = 5 + $i * 2;
            $kids[] = "$id 0 R";
            $stream = gzcompress($page);
            $objects[$id] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $W $H] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents ".($id + 1).' 0 R >>';
            $objects[$id + 1] = '<< /Length '.strlen($stream)." /Filter /FlateDecode >>\nstream\n$stream\nendstream";
        }
        $objects[2] = '<< /Type /Pages /Kids ['.implode(' ', $kids).'] /Count '.count($kids).' >>';
        ksort($objects);
        $pdf = "%PDF-1.4\n";
        $at = [];
        foreach ($objects as $id => $body) {
            $at[$id] = strlen($pdf);
            $pdf .= "$id 0 obj\n$body\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objects) + 1)."\n0000000000 65535 f \n".implode('', array_map(fn ($o) => sprintf("%010d 00000 n \n", $o), $at));

        return $pdf.'trailer << /Size '.(count($objects) + 1)." /Root 1 0 R >>\nstartxref\n$xref\n%%EOF";
    }
}
