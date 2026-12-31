<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Services\BackupService;
use App\Services\PlatformSettings;
use App\Support\ActivityLog;
use Illuminate\Http\Request;

/** Super admin → Backups (Phase 14.1). */
class BackupController extends Controller
{
    public function __construct(private BackupService $backups, private PlatformSettings $settings)
    {
    }

    public function index()
    {
        $last = \App\Models\ActivityLog::whereIn('action', ['backup.created', 'backup.failed'])->latest('id')->first();

        return view('superadmin.backups.index', [
            'backups' => $this->backups->list(),
            'enabled' => (bool) (int) $this->settings->get('backup_enabled', 1),
            'keep' => $this->backups->keep(),
            'includeFiles' => (bool) (int) $this->settings->get('backup_files', 1),
            'hasPassword' => (bool) $this->settings->get('backup_password'),
            'freeSpace' => @disk_free_space(storage_path()) ?: null,
            'lastResult' => $last,
        ]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'backup_keep' => ['required', 'integer', 'min:1', 'max:90'],
            'backup_password' => ['nullable', 'string', 'min:8', 'max:100'],
        ]);

        $values = [
            'backup_enabled' => $request->boolean('backup_enabled') ? 1 : 0,
            'backup_files' => $request->boolean('backup_files') ? 1 : 0,
            'backup_keep' => (int) $data['backup_keep'],
        ];
        if (($data['backup_password'] ?? '') !== '') {
            $values['backup_password'] = $data['backup_password'];
        }
        $this->settings->save($values);
        if ($request->boolean('clear_backup_password')) {
            $this->settings->forget('backup_password');
        }
        ActivityLog::record('settings.updated', null, 'Changed backup settings', ['changed' => array_keys($values)]);
        $this->backups->prune();

        return redirect()->route('superadmin.backups.index')->with('success', 'Backup settings saved.');
    }

    public function run()
    {
        try {
            $name = $this->backups->run();
        } catch (\Throwable $e) {
            report($e);
            ActivityLog::record('backup.failed', null, 'Backup failed: ' . $e->getMessage());

            return back()->with('error', 'Backup failed: ' . $e->getMessage());
        }
        ActivityLog::record('backup.created', null, "Backup made: {$name}");

        return redirect()->route('superadmin.backups.index')->with('success', "Backup made: {$name}");
    }

    public function download(string $name)
    {
        $path = $this->backups->path($name);
        abort_unless($path, 404);
        ActivityLog::record('backup.downloaded', null, "Downloaded backup {$name}");

        return response()->download($path, $name, ['Content-Type' => 'application/zip']);
    }

    public function destroy(string $name)
    {
        $path = $this->backups->path($name);
        abort_unless($path, 404);
        unlink($path);
        ActivityLog::record('backup.deleted', null, "Deleted backup {$name}");

        return redirect()->route('superadmin.backups.index')->with('success', "Deleted {$name}.");
    }
}
