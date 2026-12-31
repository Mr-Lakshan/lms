<?php

namespace App\Livewire;

use App\Models\Chapter;
use App\Models\Course;
use App\Models\Lesson;
use App\Models\Quiz;
use App\Services\MediaService;
use Livewire\Component;
use Livewire\WithFileUploads;

class CourseContent extends Component
{
    use WithFileUploads;

    #[\Livewire\Attributes\Locked]
    public $courseId;
    public $course;

    // Chapter Form
    public $showAddChapter = false;
    public $editingChapterId = null;
    public $chapterTitle = '';
    public $chapterDescription = '';

    // Lesson Form
    public $showAddLesson = false;
    public $editingLessonId = null;
    public $selectedChapterId = null;
    public $lessonTitle = '';
    public $lessonContentType = 'text';
    public $lessonContent = '';
    public $lessonVideoUrl = '';
    public $lessonExternalUrl = '';
    public $lessonDuration = '';
    public $lessonIsFree = false;

    // File uploads
    public $lessonPdfFile;
    public $lessonVideoFile;
    public $lessonImages = [];

    // Existing files (when editing)
    public $existingPdfFile;
    public $existingVideoFile;
    public $existingImages = [];

    public $uploadProgress = 0;

    protected $listeners = ['initializeTinyMCE'];

    protected function lessonRules(): array
    {
        $max = config('lms.uploads.max_kb');

        return [
            'lessonTitle' => 'required|min:3|max:255',
            'lessonContentType' => 'required|in:' . implode(',', array_keys(config('lms.lesson_types'))),
            'lessonContent' => 'nullable',
            'lessonVideoUrl' => 'nullable|url|max:2048',
            'lessonExternalUrl' => 'nullable|required_if:lessonContentType,link|url|max:2048',
            'lessonDuration' => 'nullable|integer|min:1',
            'lessonPdfFile' => 'nullable|mimes:pdf|max:' . $max['pdf'],
            'lessonVideoFile' => 'nullable|mimes:' . config('lms.uploads.video_mimes') . '|max:' . $max['video'],
            'lessonImages.*' => 'nullable|image|mimes:' . config('lms.uploads.image_mimes') . '|max:' . $max['image'],
        ];
    }

    protected function messages(): array
    {
        $mb = fn ($kb) => round($kb / 1024) . 'MB';
        $max = config('lms.uploads.max_kb');

        return [
            'chapterTitle.required' => 'Chapter title is required.',
            'chapterTitle.min' => 'Chapter title must be at least 3 characters.',
            'chapterTitle.max' => 'Chapter title cannot exceed 255 characters.',
            'chapterDescription.max' => 'Chapter description cannot exceed 500 characters.',

            'lessonTitle.required' => 'Lesson title is required.',
            'lessonTitle.min' => 'Lesson title must be at least 3 characters.',
            'lessonTitle.max' => 'Lesson title cannot exceed 255 characters.',
            'lessonContentType.required' => 'Please select a content type.',
            'lessonVideoUrl.url' => 'Please enter a valid URL.',
            'lessonExternalUrl.required_if' => 'Please enter the link URL.',
            'lessonExternalUrl.url' => 'Please enter a valid URL (starting with https://).',
            'lessonDuration.integer' => 'Duration must be a number.',
            'lessonDuration.min' => 'Duration must be at least 1 minute.',

            'lessonPdfFile.mimes' => 'File must be a PDF document.',
            'lessonPdfFile.max' => 'PDF file size cannot exceed ' . $mb($max['pdf']) . '.',
            'lessonVideoFile.mimes' => 'Video must be MP4, MOV, AVI, MKV, or WebM format.',
            'lessonVideoFile.max' => 'Video file size cannot exceed ' . $mb($max['video']) . '.',
            'lessonImages.*.image' => 'All files must be images.',
            'lessonImages.*.mimes' => 'Images must be JPEG, PNG, GIF, or WebP format.',
            'lessonImages.*.max' => 'Each image cannot exceed ' . $mb($max['image']) . '.',
        ];
    }

    public function mount($courseId)
    {
        $this->courseId = $courseId;
        $this->course = Course::with(['chapters.lessons.quiz', 'chapters.lessons.assignment', 'courseQuizzes.questions'])->findOrFail($courseId);

        if (! $this->course->isManageableBy(auth()->user())) {
            abort(403, 'Unauthorized action.');
        }
    }

    public function refreshCourse()
    {
        $this->course = Course::with(['chapters.lessons.quiz', 'chapters.lessons.assignment', 'courseQuizzes.questions'])->find($this->courseId);
    }

    /* ==================== SCOPED LOOKUPS ==================== */

    /** Only chapters of this course can be touched from this screen. */
    private function findChapter($chapterId): Chapter
    {
        return Chapter::where('course_id', $this->courseId)->findOrFail($chapterId);
    }

    private function findLesson($lessonId): Lesson
    {
        return Lesson::whereHas('chapter', fn ($q) => $q->where('course_id', $this->courseId))->findOrFail($lessonId);
    }

    /* ==================== CHAPTER METHODS ==================== */

    public function openAddChapter()
    {
        $this->resetChapterForm();
        $this->showAddChapter = true;
    }

    public function closeAddChapter()
    {
        $this->showAddChapter = false;
        $this->resetChapterForm();
    }

    public function saveChapter()
    {
        $this->validate([
            'chapterTitle' => 'required|min:3|max:255',
            'chapterDescription' => 'nullable|max:500',
        ]);

        try {
            if ($this->editingChapterId) {
                $this->findChapter($this->editingChapterId)->update([
                    'title' => $this->chapterTitle,
                    'description' => $this->chapterDescription,
                ]);
                session()->flash('success', 'Chapter updated successfully!');
            } else {
                Chapter::create([
                    'course_id' => $this->courseId,
                    'title' => $this->chapterTitle,
                    'description' => $this->chapterDescription,
                    'order' => (int) Chapter::where('course_id', $this->courseId)->max('order') + 1,
                ]);
                session()->flash('success', 'Chapter created successfully!');
            }

            $this->closeAddChapter();
            $this->refreshCourse();
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to save chapter: ' . $e->getMessage());
        }
    }

    public function editChapter($chapterId)
    {
        $chapter = $this->findChapter($chapterId);
        $this->editingChapterId = $chapter->id;
        $this->chapterTitle = $chapter->title;
        $this->chapterDescription = $chapter->description;
        $this->showAddChapter = true;
    }

    public function deleteChapter($chapterId)
    {
        try {
            $chapter = $this->findChapter($chapterId);

            // Delete lessons one by one so their files are removed too.
            foreach ($chapter->lessons as $lesson) {
                $lesson->delete();
            }
            $chapter->delete();

            session()->flash('success', 'Chapter deleted successfully!');
            $this->refreshCourse();
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to delete chapter: ' . $e->getMessage());
        }
    }

    public function updateChapterOrder($orderedIds)
    {
        foreach (array_values((array) $orderedIds) as $index => $id) {
            Chapter::where('course_id', $this->courseId)->where('id', $id)->update(['order' => $index + 1]);
        }

        $this->refreshCourse();
    }

    private function resetChapterForm()
    {
        $this->editingChapterId = null;
        $this->chapterTitle = '';
        $this->chapterDescription = '';
        $this->resetValidation(['chapterTitle', 'chapterDescription']);
    }

    /* ==================== LESSON METHODS ==================== */

    public function openAddLesson($chapterId)
    {
        $this->resetLessonForm();
        $this->selectedChapterId = $this->findChapter($chapterId)->id;
        $this->showAddLesson = true;

        $this->dispatch('lessonModalOpened');
    }

    public function closeAddLesson()
    {
        $this->showAddLesson = false;
        $this->resetLessonForm();
    }

    public function saveLesson(MediaService $media)
    {
        $this->validate($this->lessonRules());

        try {
            $chapter = $this->findChapter($this->selectedChapterId);
            $lesson = $this->editingLessonId ? $this->findLesson($this->editingLessonId) : null;

            $pdfPath = $this->existingPdfFile;
            $videoPath = $this->existingVideoFile;
            $imagePaths = $this->existingImages;
            $newPaths = [];

            $pdfSize = 0;
            $videoSize = 0;
            $imagesSize = 0;

            if ($this->lessonPdfFile) {
                $media->delete($this->existingPdfFile);
                $pdfPath = $newPaths[] = $media->store($this->lessonPdfFile, 'lessons/pdfs', 'lesson_pdf', $lesson);
                $pdfSize = (int) round($this->lessonPdfFile->getSize() / 1024); // KB
            }

            if ($this->lessonVideoFile) {
                $media->delete($this->existingVideoFile);
                $videoPath = $newPaths[] = $media->store($this->lessonVideoFile, 'lessons/videos', 'lesson_video', $lesson);
                $videoSize = (int) round($this->lessonVideoFile->getSize() / 1024);
            }

            // New images are added to the ones already on the lesson.
            if (!empty($this->lessonImages)) {
                foreach ($this->lessonImages as $image) {
                    $imagePaths[] = $newPaths[] = $media->store($image, 'lessons/images', 'lesson_image', $lesson);
                }
            }
            if (!empty($imagePaths)) {
                $imagesSize = (int) round(\App\Models\Media::whereIn('path', $imagePaths)->sum('size') / 1024);
            }

            $attributes = [
                'title' => $this->lessonTitle,
                'content_type' => $this->lessonContentType,
                // Phase 15: rich text is cleaned on save as well as when shown.
                'content' => $this->lessonContentType === 'text' ? \App\Support\SafeHtml::clean($this->lessonContent) : $this->lessonContent,
                'video_url' => $this->lessonVideoUrl ?: null,
                'external_url' => $this->lessonContentType === 'link' ? $this->lessonExternalUrl : ($this->lessonExternalUrl ?: null),
                'pdf_file' => $pdfPath,
                'video_file' => $videoPath,
                'images' => array_values($imagePaths),
                'duration_minutes' => $this->lessonDuration ?: null,
                'is_free' => (bool) $this->lessonIsFree,
            ];

            if ($lesson) {
                $lesson->update($attributes + [
                    'pdf_size' => $pdfSize ?: $lesson->pdf_size,
                    'video_size' => $videoSize ?: $lesson->video_size,
                    'images_size' => $imagesSize ?: null,
                ]);
                session()->flash('success', 'Lesson updated successfully!');
            } else {
                $lesson = Lesson::create($attributes + [
                    'chapter_id' => $chapter->id,
                    'pdf_size' => $pdfSize,
                    'video_size' => $videoSize,
                    'images_size' => $imagesSize,
                    'order' => (int) $chapter->lessons()->max('order') + 1,
                ]);
                session()->flash('success', 'Lesson created successfully!');
            }

            $media->assign($newPaths, $lesson);

            // New assignment lessons go straight to their settings page.
            if ($lesson->isAssignment() && ! $lesson->assignment()->exists()) {
                session()->flash('success', 'Lesson created. Now set up the assignment.');
                return $this->redirectRoute('admin.lessons.assignment', $lesson);
            }

            $this->closeAddLesson();
            $this->refreshCourse();
        } catch (\Exception $e) {
            report($e);
            session()->flash('error', 'Failed to save lesson: ' . $e->getMessage());
        }
    }

    public function editLesson($lessonId)
    {
        $lesson = $this->findLesson($lessonId);
        $this->resetValidation();
        $this->editingLessonId = $lesson->id;
        $this->selectedChapterId = $lesson->chapter_id;
        $this->lessonTitle = $lesson->title;
        $this->lessonContentType = $lesson->content_type;
        $this->lessonContent = $lesson->content;
        $this->lessonVideoUrl = $lesson->video_url;
        $this->lessonExternalUrl = $lesson->external_url;
        $this->lessonDuration = $lesson->duration_minutes;
        $this->lessonIsFree = $lesson->is_free;

        $this->lessonPdfFile = null;
        $this->lessonVideoFile = null;
        $this->lessonImages = [];
        $this->existingPdfFile = $lesson->pdf_file;
        $this->existingVideoFile = $lesson->video_file;
        $this->existingImages = $lesson->images ?? [];

        $this->showAddLesson = true;
        $this->dispatch('lessonModalOpened');
    }

    public function deleteLesson($lessonId)
    {
        try {
            $this->findLesson($lessonId)->delete();

            session()->flash('success', 'Lesson deleted successfully!');
            $this->refreshCourse();
        } catch (\Exception $e) {
            session()->flash('error', 'Failed to delete lesson: ' . $e->getMessage());
        }
    }

    public function removePdf()
    {
        $this->lessonPdfFile = null;
    }

    public function removeExistingPdf(MediaService $media)
    {
        if ($this->editingLessonId && $this->existingPdfFile) {
            $media->delete($this->existingPdfFile);
            $this->findLesson($this->editingLessonId)->update(['pdf_file' => null, 'pdf_size' => null]);
            $this->existingPdfFile = null;
        }
    }

    public function removeVideo()
    {
        $this->lessonVideoFile = null;
    }

    public function removeExistingVideo(MediaService $media)
    {
        if ($this->editingLessonId && $this->existingVideoFile) {
            $media->delete($this->existingVideoFile);
            $this->findLesson($this->editingLessonId)->update(['video_file' => null, 'video_size' => null]);
            $this->existingVideoFile = null;
        }
    }

    public function removeImage($index)
    {
        unset($this->lessonImages[$index]);
        $this->lessonImages = array_values($this->lessonImages);
    }

    public function removeExistingImage($index, MediaService $media)
    {
        if ($this->editingLessonId && isset($this->existingImages[$index])) {
            $media->delete($this->existingImages[$index]);
            unset($this->existingImages[$index]);
            $this->existingImages = array_values($this->existingImages);

            $this->findLesson($this->editingLessonId)->update(['images' => $this->existingImages]);
        }
    }

    public function updateLessonOrder($chapterId, $orderedIds)
    {
        $chapter = $this->findChapter($chapterId);

        foreach (array_values((array) $orderedIds) as $index => $id) {
            // Allows dragging a lesson into another chapter of the same course.
            Lesson::whereHas('chapter', fn ($q) => $q->where('course_id', $this->courseId))
                ->where('id', $id)
                ->update(['order' => $index + 1, 'chapter_id' => $chapter->id]);
        }

        $this->refreshCourse();
    }

    private function resetLessonForm()
    {
        $this->editingLessonId = null;
        $this->selectedChapterId = null;
        $this->lessonTitle = '';
        $this->lessonContentType = 'text';
        $this->lessonContent = '';
        $this->lessonVideoUrl = '';
        $this->lessonExternalUrl = '';
        $this->lessonDuration = '';
        $this->lessonIsFree = false;

        $this->lessonPdfFile = null;
        $this->lessonVideoFile = null;
        $this->lessonImages = [];
        $this->existingPdfFile = null;
        $this->existingVideoFile = null;
        $this->existingImages = [];
        $this->resetValidation();
    }

    public function updatedLessonContentType($value)
    {
        if ($value === 'text') {
            $this->dispatch('lessonModalOpened');
        }
    }

    public function initializeTinyMCE()
    {
        $this->dispatch('lessonModalOpened');
    }

    /* ==================== COURSE-LEVEL QUIZZES ==================== */

    /** Create a quiz attached to the course itself (e.g. a final exam) and open the builder. */
    public function addCourseQuiz()
    {
        $count = Quiz::where('course_id', $this->courseId)->whereNull('lesson_id')->count();

        $quiz = Quiz::create([
            'course_id' => $this->courseId,
            'lesson_id' => null,
            'title' => $count ? 'Course Assessment ' . ($count + 1) : 'Final Assessment',
            'passing_score' => 60,
            'is_published' => false,
        ]);

        return redirect()->route('admin.quizzes.edit', $quiz);
    }

    public function deleteCourseQuiz($quizId)
    {
        $quiz = Quiz::where('course_id', $this->courseId)->whereNull('lesson_id')->findOrFail($quizId);

        foreach ($quiz->questions as $question) {
            $question->delete(); // removes question images
        }
        $quiz->delete();

        session()->flash('success', 'Course quiz deleted.');
        $this->refreshCourse();
    }

    public function render()
    {
        return view('livewire.course-content');
    }
}
