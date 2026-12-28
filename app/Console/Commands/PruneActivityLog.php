<?php

namespace App\Console\Commands;

use App\Services\PlatformSettings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/** Deletes activity log entries older than the retention period (System Settings, default 365 days). */
class PruneActivityLog extends Command
{
    protected $signature = 'lms:prune-activity {--days= : Keep this many days (default: the System Settings value, or 365)}';

    protected $description = 'Delete old activity log entries';

    public function handle(PlatformSettings $settings): int
    {
        $days = max(30, (int) ($this->option('days') ?: $settings->get('activity_log_days') ?: 365));
        $deleted = 0;
        do {
            $ids = DB::table('activity_logs')->where('created_at', '<', now()->subDays($days))->limit(1000)->pluck('id');
            $deleted += $ids->isEmpty() ? 0 : DB::table('activity_logs')->whereIn('id', $ids)->delete();
        } while ($ids->count() === 1000);

        $this->info("Deleted {$deleted} activity log " . str('entry')->plural($deleted) . " older than {$days} days.");

        return self::SUCCESS;
    }
}
