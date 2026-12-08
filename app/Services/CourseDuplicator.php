<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Quiz;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Deep-copies a course: chapters, lessons, quizzes, questions and every uploaded file.
 * Files are physically copied because deleting a lesson deletes its files.
 */
class CourseDuplicator
{
    /** Paths created during this run, removed again if anything fails. */
    private array $created = [];

    public function __construct(private MediaService $media)
    {
    }

    public function duplicate(Course $course, ?string $newTitle = null): Course
    {
        $this->created = [];

        $course->load(['chapters.lessons.quiz.questions', 'chapters.lessons.assignment', 'courseQuizzes.questions']);

        try {
            return DB::transaction(function () use ($course, $newTitle) {
                $copy = $course->replicate(['slug', 'thumbnail']);
                $copy->title = Str::limit($newTitle ?: 'Copy of ' . $course->title, 255, '');
                $copy->slug = Course::uniqueSlug($copy->title);
                $copy->status = 'draft';
                $copy->save();

                if ($course->thumbnail) {
                    $copy->update(['thumbnail' => $this->copyFile($course->thumbnail, 'courses/thumbnails', 'course_thumbnail', $copy)]);
                }

                foreach ($course->chapters as $chapter) {
                    $newChapter = $chapter->replicate();
                    $newChapter->course_id = $copy->id;
                    $newChapter->save();

                    foreach ($chapter->lessons as $lesson) {
                        $newLesson = $lesson->replicate(['pdf_file', 'video_file', 'images', 'attachment']);
                        $newLesson->chapter_id = $newChapter->id;
                        $newLesson->save();

                        $newLesson->update([
                            'pdf_file' => $this->copyFile($lesson->pdf_file, 'lessons/pdfs', 'lesson_pdf', $newLesson),
                            'video_file' => $this->copyFile($lesson->video_file, 'lessons/videos', 'lesson_video', $newLesson),
                            'attachment' => $this->copyFile($lesson->attachment, 'lessons/attachments', 'lesson_pdf', $newLesson),
                            'images' => collect($lesson->images ?? [])
                                ->map(fn ($path) => $this->copyFile($path, 'lessons/images', 'lesson_image', $newLesson))
                                ->filter()
                                ->values()
                                ->all(),
                        ]);

                        if ($lesson->assignment) {
                            $this->copyAssignment($lesson->assignment, $copy->id, $newLesson->id);
                        }

                        if ($lesson->quiz) {
                            $this->copyQuiz($lesson->quiz, $copy->id, $newLesson->id);
                        }
                    }
                }

                foreach ($course->courseQuizzes as $quiz) {
                    $this->copyQuiz($quiz, $copy->id, null);
                }

                return $copy->fresh();
            });
        } catch (\Throwable $e) {
            foreach ($this->created as $path) {
                $this->media->delete($path);
            }
            throw $e;
        }
    }

    /** Copy the assignment settings and resource file (never the submissions). Copies start as drafts. */
    private function copyAssignment(\App\Models\Assignment $assignment, int $courseId, int $lessonId): void
    {
        $new = $assignment->replicate(['resource_path', 'resource_name', 'resource_size']);
        $new->course_id = $courseId;
        $new->lesson_id = $lessonId;
        $new->created_by = auth()->id() ?? $assignment->created_by;
        $new->is_published = false;
        $new->save();

        if ($assignment->resource_path) {
            $disk = \Illuminate\Support\Facades\Storage::disk(\App\Models\Assignment::DISK);
            if ($disk->exists($assignment->resource_path)) {
                $path = "assignments/{$new->id}/resource/" . basename($assignment->resource_path);
                $disk->copy($assignment->resource_path, $path);
                $new->update([
                    'resource_path' => $path,
                    'resource_name' => $assignment->resource_name,
                    'resource_size' => $assignment->resource_size,
                ]);
            }
        }
    }

    private function copyQuiz(Quiz $quiz, int $courseId, ?int $lessonId): Quiz
    {
        $newQuiz = $quiz->replicate();
        $newQuiz->course_id = $courseId;
        $newQuiz->lesson_id = $lessonId;
        $newQuiz->save();

        foreach ($quiz->questions as $question) {
            $newQuestion = $question->replicate(['image']);
            $newQuestion->quiz_id = $newQuiz->id;
            $newQuestion->save();

            if ($question->image) {
                $newQuestion->update([
                    'image' => $this->copyFile($question->image, 'questions/images', 'question_image', $newQuestion, $quiz->course?->organization_id),
                ]);
            }
        }

        return $newQuiz;
    }

    private function copyFile(?string $path, string $directory, string $collection, $owner, ?int $orgId = null): ?string
    {
        if (! $path || ! Storage::disk($this->media->disk())->exists($path)) {
            return null;
        }

        $orgId ??= $owner->organization_id ?? $owner->chapter?->course?->organization_id ?? null;
        $newPath = $this->media->copy($path, $directory, $collection, $owner, $orgId);

        if ($newPath) {
            $this->created[] = $newPath;
        }

        return $newPath;
    }
}
