<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Lesson;
use App\Models\Media;
use App\Models\Organization;
use App\Models\Question;

/**
 * Keeps the `media` table in step with files referenced by courses, lessons,
 * questions and logos — used for uploads made before media tracking existed.
 */
class MediaLibrarySync
{
    public function __construct(private MediaService $media)
    {
    }

    /** Register untracked files for one organization. Returns how many rows were added. */
    public function sync(Organization $organization): int
    {
        $added = 0;

        if ($this->media->register($organization->logo, 'logo', $organization, $organization->id)) {
            $added++;
        }

        Course::withTrashed()->where('organization_id', $organization->id)->each(function (Course $course) use (&$added, $organization) {
            if ($this->media->register($course->thumbnail, 'course_thumbnail', $course, $organization->id)) {
                $added++;
            }
        });

        Lesson::whereHas('chapter.course', fn ($q) => $q->withTrashed()->where('organization_id', $organization->id))
            ->each(function (Lesson $lesson) use (&$added, $organization) {
                $files = [
                    [$lesson->pdf_file, 'lesson_pdf'],
                    [$lesson->video_file, 'lesson_video'],
                    [$lesson->attachment, 'lesson_pdf'],
                ];
                foreach ($lesson->images ?? [] as $image) {
                    $files[] = [$image, 'lesson_image'];
                }
                foreach ($files as [$path, $collection]) {
                    if ($this->media->register($path, $collection, $lesson, $organization->id)) {
                        $added++;
                    }
                }
            });

        Question::whereNotNull('image')
            ->whereHas('quiz.course', fn ($q) => $q->where('organization_id', $organization->id))
            ->each(function (Question $question) use (&$added, $organization) {
                if ($this->media->register($question->image, 'question_image', $question, $organization->id)) {
                    $added++;
                }
            });

        return $added;
    }

    /**
     * Remove media rows (and files) nobody uses any more:
     *  - rows whose file is missing from disk
     *  - uploads never attached to anything, older than a day (abandoned forms)
     *  - rows whose owner record was deleted
     *
     * @return array{missing:int, abandoned:int, orphaned:int, bytes:int}
     */
    public function cleanup(Organization $organization): array
    {
        $result = ['missing' => 0, 'abandoned' => 0, 'orphaned' => 0, 'bytes' => 0];

        Media::where('organization_id', $organization->id)->each(function (Media $item) use (&$result) {
            if (! $item->existsOnDisk()) {
                $item->delete();
                $result['missing']++;
                return;
            }

            $abandoned = is_null($item->mediable_id) && $item->created_at?->lt(now()->subDay());
            $ownerGone = $item->mediable_type && $item->mediable_id && ! $item->mediable()->exists()
                && ! $this->ownerIsSoftDeleted($item);

            if ($abandoned || $ownerGone) {
                $result['bytes'] += $item->size;
                $result[$abandoned ? 'abandoned' : 'orphaned']++;
                $this->media->delete($item->path);
            }
        });

        return $result;
    }

    private function ownerIsSoftDeleted(Media $item): bool
    {
        $class = $item->mediable_type;

        return $class && method_exists($class, 'withTrashed')
            && $class::withTrashed()->whereKey($item->mediable_id)->exists();
    }
}
