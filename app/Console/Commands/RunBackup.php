<?php

namespace App\Console\Commands;

use App\Services\BackupService;
use App\Services\PlatformSettings;
use App\Support\ActivityLog;
use Illuminate\Console\Command;

/** Nightly backup (System Settings → Backups). --force runs it even when nightly backups are off. */
class RunBackup extends Command
{
    protected $signature = 'lms:backup {--force : Back up even if nightly backups are switched off}';

    protected $description = 'Back up the database and uploaded files to storage/app/backups';

    public function handle(BackupService $backups, PlatformSettings $settings): int
    {
        if (! $this->option('force') && ! (int) $settings->get('backup_enabled', 1)) {
            $this->info('Nightly backups are switched off.');

            return self::SUCCESS;
        }

        try {
            $name = $backups->run();
        } catch (\Throwable $e) {
            ActivityLog::record('backup.failed', null, 'Backup failed: ' . $e->getMessage());
            $this->error('Backup failed: ' . $e->getMessage());
            report($e);

            return self::FAILURE;
        }

        ActivityLog::record('backup.created', null, "Backup made: {$name} (nightly)");
        $this->info("Backup made: {$name}");

        return self::SUCCESS;
    }
}
