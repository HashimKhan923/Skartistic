<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The app timezone changes from UTC to Asia/Karachi (UTC+5, no daylight saving). Laravel stores local
 * times, so every time written before the change is moved by five hours to keep meaning the same moment.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->shift(5);
    }

    public function down(): void
    {
        $this->shift(-5);
    }

    private function shift(int $hours): void
    {
        if (! in_array(DB::getDriverName(), ['mysql', 'mariadb'])) {
            return;
        }
        $columns = DB::select("select c.table_name as t, c.column_name as c from information_schema.columns c
            join information_schema.tables b on b.table_schema = c.table_schema and b.table_name = c.table_name
            where c.table_schema = database() and b.table_type = 'BASE TABLE' and c.data_type in ('timestamp', 'datetime')
            order by c.table_name");
        // One statement per table inside one transaction: all of the times move, or none do
        DB::transaction(function () use ($columns, $hours) {
            foreach (collect($columns)->groupBy('t') as $table => $group) {
                $set = $group->map(fn ($row) => "`{$row->c}` = `{$row->c}` + interval $hours hour")->implode(', ');
                DB::statement("update `$table` set $set");
            }
        });
    }
};
