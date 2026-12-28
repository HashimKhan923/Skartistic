<?php

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDO;

/**
 * Writes and reads database copies in plain PHP, because the hosting account cannot start mysqldump.
 * Every row is one line that starts with "(", so a copy can be counted and replayed without guessing.
 */
class Dump
{
    /** Structure is kept, contents are not worth keeping */
    private const NO_DATA = ['cache', 'cache_locks', 'sessions', 'jobs', 'job_batches', 'password_reset_tokens', 'presences'];

    /** Never overwritten by a restoration: the record of what happened must survive it */
    private const KEEP = ['audit_logs', 'backups', 'backup_plans', 'backup_restores', 'failed_jobs', 'migrations'];

    /** @return array{rows: int, tables: int} */
    public static function write(string $file, ?Connection $db = null): array
    {
        $db ??= DB::connection();
        $mysql = self::isMysql($db);
        $pdo = $mysql ? self::reader($db) : $db->getPdo();
        $out = gzopen($file, 'wb6') ?: throw new \RuntimeException('The backup file could not be created.');
        $put = function (string $text) use ($out) {
            if (gzwrite($out, $text) !== strlen($text)) {
                throw new \RuntimeException('The backup file could not be written completely. The storage may be full.');
            }
        };
        $total = $count = 0;
        try {
            $mysql && $pdo->exec('START TRANSACTION WITH CONSISTENT SNAPSHOT');
            $put("-- Database backup\n-- structure ".self::structure($db)."\nSET NAMES utf8mb4;\nSET FOREIGN_KEY_CHECKS=0;\n");
            foreach (self::tables($db) as $table) {
                $name = self::name($table);
                $create = $mysql ? $pdo->query("SHOW CREATE TABLE $name")->fetch(PDO::FETCH_NUM)[1] : $db->scalar("select sql from sqlite_master where type = 'table' and name = ?", [$table]);
                $put("\nDROP TABLE IF EXISTS $name;\n$create;\n");
                $rows = $size = 0;
                if (! in_array($table, self::NO_DATA)) {
                    $query = $pdo->query("SELECT * FROM $name");
                    while ($row = $query->fetch(PDO::FETCH_ASSOC)) {
                        $line = '('.implode(',', array_map(fn ($v) => self::value($pdo, $v, $mysql), $row)).')';
                        if ($size === 0) {
                            $put("INSERT INTO $name (".implode(',', array_map(self::name(...), array_keys($row))).") VALUES\n".$line);
                        } else {
                            $put(",\n".$line);
                        }
                        $rows++;
                        $size += strlen($line);
                        if ($size > 500000) {
                            $put(";\n");
                            $size = 0;
                        }
                    }
                    $query->closeCursor();
                    $size && $put(";\n");
                }
                $put("-- rows $table $rows\n");
                $total += $rows;
                $count++;
            }
            $put("\nSET FOREIGN_KEY_CHECKS=1;\n-- complete $count $total\n");
        } finally {
            $closed = gzclose($out);
            $mysql && $pdo->inTransaction() && $pdo->rollBack();
        }
        if (! $closed) {
            throw new \RuntimeException('The backup file could not be closed properly.');
        }

        return ['rows' => $total, 'tables' => $count];
    }

    /** Reads the whole file again and compares it with its own counts. Returns the rows per table. */
    public static function verify(string $file): array
    {
        $tables = [];
        $rows = 0;
        $end = null;
        foreach (self::lines($file) as $line) {
            if ($line !== '' && $line[0] === '(') {
                $rows++;
            } elseif (preg_match('/^-- rows (\S+) (\d+)$/', $line, $m)) {
                if ((int) $m[2] !== $rows) {
                    throw new \RuntimeException("The table $m[1] is not complete in the backup.");
                }
                $tables[$m[1]] = $rows;
                $rows = 0;
            } elseif (preg_match('/^-- complete (\d+) (\d+)$/', $line, $m)) {
                $end = [(int) $m[1], (int) $m[2]];
            }
        }
        if ($end !== [count($tables), array_sum($tables)]) {
            throw new \RuntimeException('The backup file stops before its end.');
        }

        return $tables;
    }

    /**
     * Loads the copy into temporary tables, which exist only for this connection and touch no real data.
     *
     * @return array{rows: int, tables: int}
     */
    public static function rehearse(string $file, ?Connection $db = null): array
    {
        $db ??= DB::connection();
        $expected = self::verify($file);
        $rows = 0;
        foreach (self::statements($file) as [$kind, $table, $sql]) {
            $temp = self::name('rehearsal_'.$table);
            if ($kind === 'create') {
                // Links between tables are left out: each table is loaded by itself
                $sql = preg_replace(['/,\s*\n\s*CONSTRAINT [^\n]*?(?=,?\n)/', '/,\s*foreign key\([^)]*\) references [^(]+\([^)]*\)( on (delete|update) (cascade|set null|restrict|no action))*/i'], '', $sql);
                $db->unprepared(preg_replace('/^CREATE TABLE\s+(`[^`]+`|"[^"]+"|\S+)/', "CREATE TEMPORARY TABLE $temp", $sql));
            } elseif ($kind === 'insert') {
                $db->unprepared(preg_replace('/^INSERT INTO `[^`]+`/', "INSERT INTO $temp", $sql));
            } else {
                $found = (int) $db->scalar("select count(*) from $temp");
                $db->unprepared(self::isMysql($db) ? "DROP TEMPORARY TABLE $temp" : "DROP TABLE $temp");
                if ($found !== $expected[$table]) {
                    throw new \RuntimeException("Only $found of {$expected[$table]} rows of $table could be loaded.");
                }
                $rows += $found;
            }
        }

        return ['rows' => $rows, 'tables' => count($expected)];
    }

    /** Puts the rows back in one step: either all of it happens or none of it. The structure must be the same. */
    public static function load(string $file, ?Connection $db = null): int
    {
        $db ??= DB::connection();
        $expected = self::verify($file);
        if (self::structureOf($file) !== self::structure($db)) {
            throw new \DomainException('The dashboard was updated after this backup, so its tables no longer match. A developer has to restore this one by hand.');
        }
        $mysql = self::isMysql($db);
        $skip = array_merge(self::KEEP, self::NO_DATA);
        $total = 0;
        $db->unprepared($mysql ? 'SET FOREIGN_KEY_CHECKS=0' : 'PRAGMA foreign_keys=OFF');
        try {
            $db->transaction(function () use ($file, $db, $skip, $expected, &$total) {
                foreach (self::statements($file) as [$kind, $table, $sql]) {
                    if (in_array($table, $skip)) {
                        continue;
                    }
                    if ($kind === 'create') {
                        $db->unprepared('DELETE FROM '.self::name($table));
                    } elseif ($kind === 'insert') {
                        $db->unprepared($sql);
                    } else {
                        $found = (int) $db->scalar('select count(*) from '.self::name($table));
                        if ($found !== $expected[$table]) {
                            throw new \RuntimeException("$table has $found rows after loading, but the backup holds {$expected[$table]}.");
                        }
                        $total += $found;
                    }
                }
            });
        } finally {
            $db->unprepared($mysql ? 'SET FOREIGN_KEY_CHECKS=1' : 'PRAGMA foreign_keys=ON');
        }

        return $total;
    }

    /** Changes whenever a database update runs. */
    public static function structure(?Connection $db = null): string
    {
        return hash('sha256', ($db ?? DB::connection())->table('migrations')->orderBy('migration')->pluck('migration')->implode('|'));
    }

    private static function structureOf(string $file): ?string
    {
        foreach (self::lines($file) as $n => $line) {
            if (preg_match('/^-- structure (\w+)$/', $line, $m)) {
                return $m[1];
            }
            if ($n > 5) {
                break;
            }
        }

        return null;
    }

    /** @return \Generator<int, array{0: string, 1: string, 2: string}> create, insert or end, with its table */
    private static function statements(string $file): \Generator
    {
        $table = $sql = null;
        foreach (self::lines($file) as $line) {
            if ($sql === null) {
                if (preg_match('/^DROP TABLE IF EXISTS `([^`]+)`;$/', $line, $m)) {
                    $table = $m[1];
                } elseif (preg_match('/^-- rows (\S+) \d+$/', $line, $m)) {
                    yield ['end', $m[1], ''];
                } elseif (preg_match('/^(CREATE TABLE|INSERT INTO) /i', $line)) {
                    $sql = $line;
                }
            } else {
                $sql .= "\n".$line;
            }
            if ($sql !== null && str_ends_with($line, ';')) {
                yield [stripos($sql, 'CREATE') === 0 ? 'create' : 'insert', $table, $sql];
                $sql = null;
            }
        }
    }

    private static function lines(string $file): \Generator
    {
        $in = @gzopen($file, 'rb') ?: throw new \RuntimeException('The backup file cannot be opened.');
        try {
            while (! gzeof($in)) {
                $line = '';
                do {
                    $part = @gzgets($in, 65536);
                    if ($part === false) {
                        if (gzeof($in)) {
                            break;
                        }
                        throw new \RuntimeException('The backup file is damaged.');
                    }
                    $line .= $part;
                } while (! str_ends_with($part, "\n"));
                yield rtrim($line, "\n");
            }
        } finally {
            gzclose($in);
        }
    }

    private static function value(PDO $pdo, mixed $value, bool $mysql): string
    {
        if ($value === null) {
            return 'NULL';
        }
        if (is_int($value) || is_float($value)) {
            return (string) $value;
        }
        if (! mb_check_encoding($value, 'UTF-8')) {
            return ($mysql ? '0x' : "X'").bin2hex($value).($mysql ? '' : "'");
        }

        return $mysql ? $pdo->quote($value) : str_replace(["\r", "\n"], ["'||char(13)||'", "'||char(10)||'"], $pdo->quote($value));
    }

    private static function name(string $name): string
    {
        return '`'.str_replace('`', '', $name).'`';
    }

    private static function isMysql(Connection $db): bool
    {
        return in_array($db->getDriverName(), ['mysql', 'mariadb']);
    }

    /** @return array<int, string> */
    private static function tables(Connection $db): array
    {
        return self::isMysql($db)
            ? array_map(fn ($r) => array_values((array) $r)[0], $db->select("select table_name from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE' order by table_name"))
            : array_map(fn ($r) => $r->name, $db->select("select name from sqlite_master where type = 'table' and name not like 'sqlite_%' order by name"));
    }

    /** A second connection that streams rows, so a large table never has to fit in memory. */
    private static function reader(Connection $db): PDO
    {
        $config = $db->getConfig();
        $config['options'] = [PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => false] + ($config['options'] ?? []);

        return app('db.factory')->make(['name' => 'backup-reader'] + $config, 'backup-reader')->getPdo();
    }
}
