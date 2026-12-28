<?php

namespace App\Support;

/** Reads the rows of a CSV or Excel file, and works out which column holds what. */
class ContactFile
{
    private const NAMES = [
        'email' => ['email', 'e-mail', 'email address', 'e-mail address', 'mail'], 'name' => ['name', 'full name', 'contact', 'contact name', 'client name'], 'first' => ['first name', 'firstname', 'given name'], 'last' => ['last name', 'lastname', 'surname', 'family name'],
        'company' => ['company', 'company name', 'business', 'business name', 'organisation', 'organization'], 'phone' => ['phone', 'phone number', 'mobile', 'telephone', 'whatsapp', 'contact number'], 'tags' => ['tags', 'tag', 'labels'], 'category' => ['category', 'type', 'kind'],
    ];

    /** @return array<int, array<int, string>> */
    public static function rows(string $path, string $extension): array
    {
        $rows = strtolower($extension) === 'xlsx' ? self::xlsx($path) : self::csv($path);
        $rows = array_values(array_filter(array_map(fn ($r) => array_map(fn ($v) => mb_substr(trim((string) $v), 0, 500), $r), $rows), fn ($r) => implode('', $r) !== ''));
        if (! $rows) {
            throw new \DomainException('This file has no rows that can be read.');
        }
        if (count($rows) > config('email.import_rows') + 1) {
            throw new \DomainException('This file has more than '.number_format(config('email.import_rows')).' rows. Split it into smaller files.');
        }

        return $rows;
    }

    private static function csv(string $path): array
    {
        $text = file_get_contents($path);
        $text = str_starts_with($text, "\xFF\xFE") ? mb_convert_encoding(substr($text, 2), 'UTF-8', 'UTF-16LE') : preg_replace('/^\xEF\xBB\xBF/', '', $text);
        if (! mb_check_encoding($text, 'UTF-8')) {
            $text = mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
        }
        $first = strtok($text, "\r\n") ?: '';
        $by = collect([',', ';', "\t"])->sortByDesc(fn ($d) => substr_count($first, $d))->first();
        $h = fopen('php://temp', 'r+');
        fwrite($h, str_replace("\r\n", "\n", str_contains($text, "\n") ? $text : str_replace("\r", "\n", $text)));
        rewind($h);
        for ($rows = []; ($r = fgetcsv($h, null, $by, '"', '')) !== false && count($rows) <= config('email.import_rows') + 1;) {
            $rows[] = $r;
        }
        fclose($h);

        return $rows;
    }

    private static function xlsx(string $path): array
    {
        $zip = new \ZipArchive;
        if ($zip->open($path) !== true) {
            throw new \DomainException('This Excel file could not be opened. Save it as CSV and try again.');
        }
        $read = function (string $name) use ($zip) {
            $size = $zip->statName($name)['size'] ?? null;
            if ($size === null) {
                return null;
            }
            if ($size > 40 * 1048576) {
                throw new \DomainException('This Excel file is too large. Save it as CSV and try again.');
            }
            $xml = $zip->getFromName($name);

            // Office files never need this, and it can be misused
            return str_contains($xml, '<!DOCTYPE') ? null : (@simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET) ?: null);
        };
        $text = fn ($node) => isset($node->t) ? (string) $node->t : implode('', array_map(fn ($r) => (string) $r->t, iterator_to_array($node->r, false)));
        $shared = [];
        foreach ($read('xl/sharedStrings.xml')?->si ?? [] as $si) {
            $shared[] = $text($si);
        }
        $sheet = $read('xl/worksheets/sheet1.xml');
        if (! $sheet) {
            throw new \DomainException('The first sheet of this Excel file could not be read. Save it as CSV and try again.');
        }
        $rows = [];
        foreach ($sheet->sheetData->row as $row) {
            $cells = [];
            foreach ($row->c as $i) {
                $at = 0;
                foreach (str_split(preg_replace('/\d/', '', (string) $i['r']) ?: 'A') as $ch) {
                    $at = $at * 26 + ord($ch) - 64;
                }
                if ($at < 1 || $at > 200) {
                    continue;
                }
                $v = (string) $i->v;
                $cells[$at - 1] = match ((string) $i['t']) {
                    's' => $shared[(int) $v] ?? '', 'inlineStr' => $text($i->is), default => preg_match('/^\d+(\.\d+)?E\+\d+$/i', $v) ? number_format((float) $v, 0, '', '') : $v,
                };
            }
            if ($cells) {
                $rows[] = array_replace(array_fill(0, max(array_keys($cells)) + 1, ''), $cells);
            }
            if (count($rows) > config('email.import_rows') + 1) {
                break;
            }
        }
        $zip->close();

        return $rows;
    }

    /** @return array{0: array<string, int>, 1: bool} column of each field, and whether the first row holds titles */
    public static function columns(array $rows): array
    {
        $map = [];
        foreach ($rows[0] as $i => $title) {
            foreach (self::NAMES as $field => $names) {
                if (! isset($map[$field]) && in_array(mb_strtolower(trim(str_replace('_', ' ', $title))), $names)) {
                    $map[$field] = $i;
                }
            }
        }
        if ($map) {
            return [$map, true];
        }
        foreach ($rows[0] as $i => $value) {
            if (filter_var($value, FILTER_VALIDATE_EMAIL)) {
                return [['email' => $i], false];
            }
        }

        return [[], true];
    }

    /** @return array{good: array<string, array>, bad: array<int, string>, twice: int} rows by email address */
    public static function people(array $rows, array $map, bool $titles): array
    {
        $good = $bad = [];
        $twice = 0;
        $get = fn (array $r, string $f) => isset($map[$f]) ? trim($r[$map[$f]] ?? '') : '';
        $labels = array_change_key_case(array_flip(array_map('mb_strtolower', config('email.categories')))) + array_combine($k = array_keys(config('email.categories')), $k);
        foreach (array_slice($rows, $titles ? 1 : 0) as $r) {
            $email = mb_strtolower($get($r, 'email'));
            if (! filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) {
                $bad[] = $email !== '' ? $email : implode(' ', array_slice(array_filter($r), 0, 3));

                continue;
            }
            if (isset($good[$email])) {
                $twice++;

                continue;
            }
            $name = $get($r, 'name') ?: trim($get($r, 'first').' '.$get($r, 'last'));
            $good[$email] = ['email' => $email, 'name' => mb_substr($name, 0, 190) ?: null, 'company' => mb_substr($get($r, 'company'), 0, 190) ?: null, 'phone' => mb_substr($get($r, 'phone'), 0, 60) ?: null,
                'tags' => Library::tags(str_replace(';', ',', $get($r, 'tags')) ?: null), 'category' => $labels[mb_strtolower($get($r, 'category'))] ?? null];
        }

        return ['good' => $good, 'bad' => $bad, 'twice' => $twice];
    }

    /** A cell that starts like a formula would run in Excel, so it gets a quote mark in front. */
    public static function cell(?string $v): string
    {
        $v = (string) $v;

        return preg_match('/^[=@\t\r]|^[+\-](?![\d\s()-]+$)/', $v) ? "'".$v : $v;
    }
}
