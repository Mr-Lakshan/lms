<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;
use ZipArchive;

/**
 * Backups (Phase 14.1): one zip with the whole database (database.sql) and the uploaded files
 * (storage/app/public and storage/app/private), optionally protected with a password (AES-256).
 * The database is written by PHP itself, so no mysqldump program is needed on the server.
 */
class BackupService
{
    public const NAME_PATTERN = '/^backup-\d{4}-\d{2}-\d{2}-\d{6}\.zip$/';

    /** Tables whose rows aren't worth keeping (only their structure is saved). */
    private const SKIP_DATA = ['sessions', 'cache', 'cache_locks', 'jobs', 'job_batches'];

    public function __construct(private PlatformSettings $settings)
    {
    }

    public function directory(): string
    {
        $dir = storage_path('app/backups');
        if (! is_dir($dir)) {
            mkdir($dir, 0750, true);
            file_put_contents($dir . '/.gitignore', "*\n!.gitignore\n");
        }

        return $dir;
    }

    public function keep(): int
    {
        return max(1, (int) $this->settings->get('backup_keep', 7));
    }

    /** Make a backup now; returns the zip's file name. */
    public function run(): string
    {
        @set_time_limit(0);
        $dir = $this->directory();
        $name = 'backup-' . now()->format('Y-m-d-His') . '.zip';
        $tmpZip = $dir . '/.' . $name . '.part';
        $sqlFile = tempnam(sys_get_temp_dir(), 'lms-db-');

        try {
            $tables = $this->dumpDatabase($sqlFile);

            $zip = new ZipArchive();
            if ($zip->open($tmpZip, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the backup file in ' . $dir . '.');
            }
            $password = (string) $this->settings->get('backup_password');
            if ($password !== '') {
                $zip->setPassword($password);
            }
            $add = function (string $path, string $entry) use ($zip, $password) {
                $zip->addFile($path, $entry);
                if ($password !== '') {
                    $zip->setEncryptionName($entry, ZipArchive::EM_AES_256);
                }
            };

            $add($sqlFile, 'database.sql');

            $files = 0;
            $bytes = 0;
            if ((int) $this->settings->get('backup_files', 1)) {
                foreach (['public', 'private'] as $folder) {
                    $root = storage_path('app/' . $folder);
                    if (! is_dir($root)) {
                        continue;
                    }
                    $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
                    foreach ($it as $file) {
                        if ($file->isFile() && $file->isReadable() && $file->getFilename() !== '.gitignore') {
                            $add($file->getPathname(), 'files/' . $folder . '/' . str_replace('\\', '/', substr($file->getPathname(), strlen($root) + 1)));
                            $files++;
                            $bytes += $file->getSize();
                        }
                    }
                }
            }

            $zip->addFromString('backup.json', json_encode([
                'made_at' => now()->toIso8601String(),
                'app' => config('app.name'),
                'app_url' => config('app.url'),
                'database_driver' => DB::connection()->getDriverName(),
                'tables' => $tables,
                'files' => $files,
                'files_bytes' => $bytes,
                'encrypted' => $password !== '',
                'restore' => 'Import database.sql into an empty database, then copy files/public to storage/app/public and files/private to storage/app/private.',
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
            if ($password !== '') {
                $zip->setEncryptionName('backup.json', ZipArchive::EM_AES_256);
            }

            if (! $zip->close()) {
                throw new RuntimeException('Could not finish the backup file (disk full?).');
            }
            rename($tmpZip, $dir . '/' . $name);
        } finally {
            @unlink($sqlFile);
            @unlink($tmpZip);
        }

        $this->prune();

        return $name;
    }

    /** Keep only the newest N backups. */
    public function prune(): int
    {
        $deleted = 0;
        foreach ($this->list()->slice($this->keep()) as $backup) {
            $deleted += (int) @unlink($backup['path']);
        }

        return $deleted;
    }

    /** Newest first. */
    public function list()
    {
        return collect(glob($this->directory() . '/backup-*.zip') ?: [])
            ->filter(fn ($path) => preg_match(self::NAME_PATTERN, basename($path)))
            ->map(fn ($path) => ['name' => basename($path), 'path' => $path, 'size' => filesize($path), 'time' => filemtime($path)])
            ->sortByDesc('name')->values();
    }

    public function path(string $name): ?string
    {
        if (! preg_match(self::NAME_PATTERN, $name)) {
            return null;
        }
        $path = $this->directory() . '/' . $name;

        return is_file($path) ? $path : null;
    }

    /** Write the database as SQL; returns the number of tables. */
    private function dumpDatabase(string $file): int
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $pdo = $connection->getPdo();
        $out = fopen($file, 'w');

        fwrite($out, '-- LMS database backup, ' . now()->toDateTimeString() . " ({$driver})\n\n");

        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            fwrite($out, "/*!40101 SET NAMES utf8mb4 */;\nSET FOREIGN_KEY_CHECKS=0;\nSET SQL_MODE='NO_AUTO_VALUE_ON_ZERO';\n\n");
            $tables = collect($connection->select("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'"))->map(fn ($r) => array_values((array) $r)[0]);
            foreach ($tables as $table) {
                $create = array_values((array) $connection->selectOne('SHOW CREATE TABLE `' . str_replace('`', '``', $table) . '`'))[1];
                fwrite($out, "DROP TABLE IF EXISTS `{$table}`;\n{$create};\n\n");
                if (! in_array($table, self::SKIP_DATA, true)) {
                    // Rows are streamed (not loaded into memory all at once).
                    // (PHP 8.4+ names the option Pdo\Mysql::ATTR_USE_BUFFERED_QUERY; the old name is deprecated in 8.5.)
                    $attr = defined('Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') ? constant('Pdo\Mysql::ATTR_USE_BUFFERED_QUERY') : \PDO::MYSQL_ATTR_USE_BUFFERED_QUERY;
                    $buffered = $pdo->getAttribute($attr);
                    $pdo->setAttribute($attr, false);
                    try {
                        $this->writeRows($out, $pdo, $table, '`');
                    } finally {
                        $pdo->setAttribute($attr, $buffered);
                    }
                }
            }
            fwrite($out, "SET FOREIGN_KEY_CHECKS=1;\n");
        } elseif ($driver === 'sqlite') {
            fwrite($out, "PRAGMA foreign_keys=OFF;\nBEGIN TRANSACTION;\n\n");
            $tables = collect($connection->select("SELECT name, sql FROM sqlite_master WHERE type = 'table' AND name NOT LIKE 'sqlite_%' ORDER BY name"));
            foreach ($tables as $table) {
                fwrite($out, "DROP TABLE IF EXISTS \"{$table->name}\";\n{$table->sql};\n\n");
                if (! in_array($table->name, self::SKIP_DATA, true)) {
                    $this->writeRows($out, $pdo, $table->name, '"');
                }
            }
            foreach ($connection->select("SELECT sql FROM sqlite_master WHERE type = 'index' AND sql IS NOT NULL") as $index) {
                fwrite($out, $index->sql . ";\n");
            }
            fwrite($out, "\nCOMMIT;\nPRAGMA foreign_keys=ON;\n");
            $tables = $tables->pluck('name');
        } else {
            fclose($out);
            throw new RuntimeException("Backups support MySQL, MariaDB and SQLite databases (this one is {$driver}).");
        }

        fclose($out);

        return $tables->count();
    }

    private function writeRows($out, \PDO $pdo, string $table, string $q): void
    {
        $stmt = $pdo->query('SELECT * FROM ' . $q . str_replace($q, $q . $q, $table) . $q);
        $batch = [];
        $columns = null;
        while ($row = $stmt->fetch(\PDO::FETCH_ASSOC)) {
            $columns ??= implode(', ', array_map(fn ($c) => $q . $c . $q, array_keys($row)));
            $batch[] = '(' . implode(', ', array_map(fn ($v) => $v === null ? 'NULL' : (is_int($v) || is_float($v) ? (string) $v : $pdo->quote((string) $v)), $row)) . ')';
            if (count($batch) === 200) {
                fwrite($out, "INSERT INTO {$q}{$table}{$q} ({$columns}) VALUES\n" . implode(",\n", $batch) . ";\n");
                $batch = [];
            }
        }
        if ($batch) {
            fwrite($out, "INSERT INTO {$q}{$table}{$q} ({$columns}) VALUES\n" . implode(",\n", $batch) . ";\n");
        }
        $stmt->closeCursor();
        fwrite($out, "\n");
    }

    public static function humanSize(int $bytes): string
    {
        foreach (['B', 'KB', 'MB', 'GB', 'TB'] as $unit) {
            if ($bytes < 1024 || $unit === 'TB') {
                return ($unit === 'B' ? $bytes : number_format($bytes, 1)) . ' ' . $unit;
            }
            $bytes /= 1024;
        }

        return Str::of((string) $bytes)->toString();
    }
}
