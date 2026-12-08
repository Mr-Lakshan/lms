<?php

namespace App\Console\Commands;

use App\Models\Organization;
use App\Services\MediaLibrarySync;
use Illuminate\Console\Command;

class SyncMediaLibrary extends Command
{
    protected $signature = 'lms:media-sync {--cleanup : Also remove missing, abandoned and orphaned files}';

    protected $description = 'Register previously uploaded files in the media library (and optionally clean up unused files)';

    public function handle(MediaLibrarySync $sync): int
    {
        Organization::query()->each(function (Organization $organization) use ($sync) {
            $added = $sync->sync($organization);
            $this->line("{$organization->name}: {$added} file(s) registered");

            if ($this->option('cleanup')) {
                $r = $sync->cleanup($organization);
                $this->line("  cleanup: {$r['missing']} missing, {$r['abandoned']} abandoned, {$r['orphaned']} orphaned removed");
            }
        });

        $this->info('Media library sync finished.');

        return self::SUCCESS;
    }
}
