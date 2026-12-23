<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * On MySQL / MariaDB servers with explicit_defaults_for_timestamp=OFF, the first NOT NULL
 * TIMESTAMP column of a table silently gets "DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP".
 * Then every save of the row overwrites that date with the current time (a live class's start
 * time, a quiz attempt's start time, a certificate's issue date, ...).
 *
 * This removes the ON UPDATE part from such columns (updated_at is left alone). The column type
 * and the stored values don't change. Servers without the problem: nothing to do.
 */
return new class extends Migration
{
    public function up(): void
    {
        $driver = DB::connection()->getDriverName();
        if (! in_array($driver, ['mysql', 'mariadb'], true)) {
            return;
        }

        $columns = DB::select(
            "SELECT TABLE_NAME AS t, COLUMN_NAME AS c, IS_NULLABLE AS n FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND DATA_TYPE = 'timestamp'
               AND LOWER(EXTRA) LIKE '%on update%' AND COLUMN_NAME <> 'updated_at'"
        );

        foreach ($columns as $col) {
            $null = $col->n === 'YES' ? 'NULL' : 'NOT NULL';
            DB::statement("ALTER TABLE `{$col->t}` MODIFY `{$col->c}` TIMESTAMP {$null} DEFAULT CURRENT_TIMESTAMP");
        }
    }

    public function down(): void
    {
        // Nothing to undo: the automatic overwrite was never wanted.
    }
};
