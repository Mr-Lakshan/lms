<?php

namespace App\Observers;

use App\Models\Course;
use App\Models\Organization;
use App\Support\ActivityLog;
use Illuminate\Database\Eloquent\Model;

/** Activity log entries for changes that can happen from several places (Phase 14.1). */
class ActivityObserver
{
    /** Organization columns that change by themselves or are logged elsewhere. */
    private const ORG_IGNORE = ['updated_at', 'created_at', 'storage_used', 'two_factor_policy', 'domain_checked_at'];

    public function created(Model $model): void
    {
        if ($model instanceof Course && auth()->check()) {
            ActivityLog::record('course.created', $model, "Created course \"{$model->title}\"");
        }
    }

    public function updated(Model $model): void
    {
        if (! auth()->check()) {
            return; // webhooks, scheduled jobs and the installer aren't someone's action
        }

        if ($model instanceof Course && $model->wasChanged('status')) {
            ActivityLog::record('course.status', $model, "\"{$model->title}\": {$model->getOriginal('status')} → {$model->status}");
        }

        if ($model instanceof Organization) {
            $changed = array_values(array_diff(array_keys($model->getChanges()), self::ORG_IGNORE));
            if ($changed) {
                ActivityLog::record('settings.updated', $model, 'Changed organization settings: ' . implode(', ', array_map(fn ($k) => str_replace('_', ' ', $k), $changed)),
                    ['changed' => $changed], organizationId: $model->id);
            }
        }
    }
}
