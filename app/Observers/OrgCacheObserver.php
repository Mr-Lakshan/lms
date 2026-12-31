<?php

namespace App\Observers;

use App\Support\OrgCache;
use Illuminate\Database\Eloquent\Model;

/** Moves an organization's cache version on when data behind its dashboard numbers changes. */
class OrgCacheObserver
{
    public function saved(Model $model): void
    {
        OrgCache::bump($this->organizationId($model));
    }

    public function deleted(Model $model): void
    {
        OrgCache::bump($this->organizationId($model));
    }

    private function organizationId(Model $model): ?int
    {
        return match (true) {
            isset($model->organization_id) => (int) $model->organization_id,
            isset($model->course_id) => OrgCache::forCourse((int) $model->course_id),
            isset($model->quiz_id) => OrgCache::forQuiz((int) $model->quiz_id),
            isset($model->assignment_id) => OrgCache::forCourse(\Illuminate\Support\Facades\DB::table('assignments')->where('id', $model->assignment_id)->value('course_id')),
            default => null,
        };
    }
}
