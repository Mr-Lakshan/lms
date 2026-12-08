<?php

namespace Tests\Feature\Lms;

use App\Livewire\CourseContent;
use App\Livewire\CourseList;
use App\Livewire\CreateCourse;
use App\Livewire\EditCourse;
use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Lesson;
use App\Models\Media;
use App\Models\Organization;
use App\Models\Question;
use App\Services\CourseDuplicator;
use App\Services\MediaLibrarySync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class CourseManagementPhase4Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('public');
        $this->setUpOrganization();
    }

    /* ---------- 4.1 Course CRUD ---------- */

    public function test_course_can_be_created_with_an_assigned_teacher(): void
    {
        $this->actingAs($this->admin);

        Livewire::test(CreateCourse::class)
            ->set('title', 'Physics 101')
            ->set('description', 'Forces, motion and energy.')
            ->set('teacher_id', $this->teacher->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect();

        $course = Course::where('title', 'Physics 101')->firstOrFail();
        $this->assertSame($this->teacher->id, $course->teacher_id);
        $this->assertSame($this->org->id, $course->organization_id);
    }

    public function test_teacher_from_another_organization_cannot_be_assigned(): void
    {
        $outsider = $this->makeUser('teacher', Organization::create(['name' => 'Other']));
        $this->actingAs($this->admin);

        Livewire::test(CreateCourse::class)
            ->set('title', 'Physics 101')
            ->set('description', 'Forces, motion and energy.')
            ->set('teacher_id', $outsider->id)
            ->call('save')
            ->assertHasErrors('teacher_id');

        $this->assertDatabaseMissing('courses', ['title' => 'Physics 101']);
    }

    public function test_courses_with_the_same_title_get_unique_slugs_even_after_soft_delete(): void
    {
        $this->actingAs($this->admin);
        $first = $this->makeCourse(['title' => 'Same Title']);
        $first->delete(); // soft delete keeps the slug in the unique index

        foreach (range(1, 2) as $i) {
            Livewire::test(CreateCourse::class)
                ->set('title', 'Same Title')
                ->set('description', 'Duplicate titles must not crash.')
                ->set('teacher_id', $this->teacher->id)
                ->call('save')
                ->assertHasNoErrors();
        }

        $slugs = Course::withTrashed()->where('title', 'Same Title')->pluck('slug')->all();
        $this->assertCount(3, array_unique($slugs));
    }

    public function test_edit_course_can_reassign_teacher_and_cleans_tags(): void
    {
        $course = $this->makeCourse();
        $otherTeacher = $this->makeUser('teacher', $this->org);
        $this->actingAs($this->admin);

        Livewire::test(EditCourse::class, ['courseId' => $course->id])
            ->set('teacher_id', $otherTeacher->id)
            ->set('tags', ' php,  laravel , ,php ')
            ->call('update')
            ->assertHasNoErrors();

        $course->refresh();
        $this->assertSame($otherTeacher->id, $course->teacher_id);
        $this->assertSame(['php', 'laravel'], $course->tags);
    }

    public function test_course_duplication_copies_structure_quizzes_and_files(): void
    {
        $this->actingAs($this->admin);
        $course = $this->makeCourse(['thumbnail' => 'courses/thumbnails/a.jpg']);
        Storage::disk('public')->put('courses/thumbnails/a.jpg', 'img');
        Storage::disk('public')->put('lessons/pdfs/doc.pdf', 'pdf');
        Storage::disk('public')->put('questions/images/q.png', 'png');

        $pdfLesson = $this->makeLesson($course, ['content_type' => 'pdf', 'pdf_file' => 'lessons/pdfs/doc.pdf']);
        $quiz = $this->makeQuiz($course);
        $quiz->questions->first()->update(['image' => 'questions/images/q.png']);

        $copy = app(CourseDuplicator::class)->duplicate($course->fresh());

        $this->assertSame('Copy of Intro to Testing', $copy->title);
        $this->assertSame('draft', $copy->status);
        $this->assertNotSame($course->slug, $copy->slug);
        $this->assertSame(2, $copy->lessons()->count());

        $copiedPdf = $copy->lessons()->where('content_type', 'pdf')->first();
        $this->assertNotSame($pdfLesson->pdf_file, $copiedPdf->pdf_file);
        Storage::disk('public')->assertExists($copiedPdf->pdf_file);
        Storage::disk('public')->assertExists($copy->thumbnail);

        $copiedQuiz = $copy->allQuizzes()->with('questions')->first();
        $this->assertNotNull($copiedQuiz);
        $this->assertSame($copy->id, $copiedQuiz->course_id);
        $this->assertCount(4, $copiedQuiz->questions);
        Storage::disk('public')->assertExists($copiedQuiz->questions->first()->image);

        // Deleting the copy's lesson must not remove the original's file.
        $copiedPdf->delete();
        Storage::disk('public')->assertExists('lessons/pdfs/doc.pdf');
    }

    public function test_course_list_duplicate_action_and_real_counts(): void
    {
        $course = $this->makeCourse();
        $this->makeLesson($course);
        Enrollment::create(['user_id' => $this->student->id, 'course_id' => $course->id]);
        $this->actingAs($this->admin);

        Livewire::test(CourseList::class)
            ->assertSee('1 Chapter')
            ->assertSee('1 Student')
            ->call('duplicateCourse', $course->id)
            ->assertSee('Course duplicated');

        $this->assertSame(2, Course::count());
    }

    /* ---------- 4.2 Content builder ---------- */

    public function test_external_link_lesson_requires_a_valid_url(): void
    {
        $course = $this->makeCourse();
        $chapter = \App\Models\Chapter::create(['course_id' => $course->id, 'title' => 'Links', 'order' => 1]);
        $this->actingAs($this->admin);

        Livewire::test(CourseContent::class, ['courseId' => $course->id])
            ->call('openAddLesson', $chapter->id)
            ->set('lessonTitle', 'Read the docs')
            ->set('lessonContentType', 'link')
            ->set('lessonExternalUrl', 'not a url')
            ->call('saveLesson')
            ->assertHasErrors('lessonExternalUrl')
            ->set('lessonExternalUrl', 'https://laravel.com/docs')
            ->call('saveLesson')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('lessons', ['title' => 'Read the docs', 'content_type' => 'link', 'external_url' => 'https://laravel.com/docs']);
    }

    public function test_content_builder_cannot_touch_lessons_of_another_course(): void
    {
        $mine = $this->makeCourse();
        $other = \App\Models\Organization::create(['name' => 'Other Org']);
        $foreignCourse = $this->makeCourse(['title' => 'Foreign'], $other, $this->makeUser('teacher', $other));
        $foreignLesson = $this->makeLesson($foreignCourse);
        $this->actingAs($this->admin);

        try {
            Livewire::test(CourseContent::class, ['courseId' => $mine->id])->call('deleteLesson', $foreignLesson->id);
        } catch (\Throwable $e) {
            // either an exception or a flashed error is acceptable
        }

        $this->assertDatabaseHas('lessons', ['id' => $foreignLesson->id]);
    }

    public function test_lesson_preview_renders_every_lesson_type(): void
    {
        $course = $this->makeCourse();
        $lessons = [
            $this->makeLesson($course, ['title' => 'Text lesson', 'content_type' => 'text', 'content' => '<h2>Big heading</h2>']),
            $this->makeLesson($course, ['title' => 'Video lesson', 'content_type' => 'video', 'video_url' => 'https://youtu.be/dQw4w9WgXcQ']),
            $this->makeLesson($course, ['title' => 'PDF lesson', 'content_type' => 'pdf']),
            $this->makeLesson($course, ['title' => 'Link lesson', 'content_type' => 'link', 'external_url' => 'https://example.com/a']),
        ];
        $quiz = $this->makeQuiz($course);

        $this->actingAs($this->admin);
        $this->get(route('admin.lessons.preview', $lessons[0]))->assertOk()->assertSee('Big heading', false)->assertSee('Video lesson');
        $this->get(route('admin.lessons.preview', $lessons[1]))->assertOk()->assertSee('youtube.com/embed/dQw4w9WgXcQ', false);
        $this->get(route('admin.lessons.preview', $lessons[2]))->assertOk()->assertSee('No PDF uploaded');
        $this->get(route('admin.lessons.preview', $lessons[3]))->assertOk()->assertSee('https://example.com/a');
        $this->get(route('admin.lessons.preview', $quiz->lesson))->assertOk()->assertSee('Chapter Quiz');
    }

    public function test_lesson_preview_is_blocked_for_other_organizations(): void
    {
        $other = \App\Models\Organization::create(['name' => 'Other Org']);
        $lesson = $this->makeLesson($this->makeCourse([], $other, $this->makeUser('teacher', $other)));

        $this->actingAs($this->admin)->get(route('admin.lessons.preview', $lesson))->assertForbidden();
    }

    public function test_course_level_quiz_can_be_added_and_opened_in_builder(): void
    {
        $course = $this->makeCourse();
        $this->actingAs($this->admin);

        Livewire::test(CourseContent::class, ['courseId' => $course->id])
            ->call('addCourseQuiz')
            ->assertRedirect();

        $quiz = $course->courseQuizzes()->firstOrFail();
        $this->assertNull($quiz->lesson_id);

        $this->get(route('admin.quizzes.edit', $quiz))->assertOk()->assertSee('Course-level quiz');
    }

    /* ---------- 4.3 Media ---------- */

    public function test_uploaded_lesson_image_is_optimized_and_tracked(): void
    {
        $course = $this->makeCourse();
        $chapter = \App\Models\Chapter::create(['course_id' => $course->id, 'title' => 'Images', 'order' => 1]);
        $this->actingAs($this->admin);

        $big = UploadedFile::fake()->image('huge.jpg', 4000, 3000)->size(3000);

        Livewire::test(CourseContent::class, ['courseId' => $course->id])
            ->call('openAddLesson', $chapter->id)
            ->set('lessonTitle', 'Picture lesson')
            ->set('lessonContentType', 'text')
            ->set('lessonImages', [$big])
            ->call('saveLesson')
            ->assertHasNoErrors();

        $lesson = Lesson::where('title', 'Picture lesson')->firstOrFail();
        $media = Media::where('path', $lesson->images[0])->firstOrFail();

        $this->assertSame($this->org->id, $media->organization_id);
        $this->assertSame('lesson_image', $media->collection);
        $this->assertSame($lesson->id, $media->mediable_id);
        $this->assertLessThanOrEqual(1920, $media->width);
        Storage::disk('public')->assertExists($media->path);
    }

    public function test_oversized_pdf_is_rejected(): void
    {
        config(['lms.uploads.max_kb.pdf' => 100]);
        $course = $this->makeCourse();
        $chapter = \App\Models\Chapter::create(['course_id' => $course->id, 'title' => 'Docs', 'order' => 1]);
        $this->actingAs($this->admin);

        Livewire::test(CourseContent::class, ['courseId' => $course->id])
            ->call('openAddLesson', $chapter->id)
            ->set('lessonTitle', 'Big PDF')
            ->set('lessonContentType', 'pdf')
            ->set('lessonPdfFile', UploadedFile::fake()->create('big.pdf', 500, 'application/pdf'))
            ->call('saveLesson')
            ->assertHasErrors('lessonPdfFile');
    }

    public function test_media_page_sync_and_cleanup(): void
    {
        $course = $this->makeCourse(['thumbnail' => 'courses/thumbnails/legacy.jpg']);
        Storage::disk('public')->put('courses/thumbnails/legacy.jpg', str_repeat('x', 2048));
        // An abandoned upload (never attached), two days old.
        Storage::disk('public')->put('lessons/pdfs/abandoned.pdf', 'pdf');
        $abandoned = Media::create(['organization_id' => $this->org->id, 'collection' => 'lesson_pdf', 'path' => 'lessons/pdfs/abandoned.pdf', 'size' => 3]);
        $abandoned->forceFill(['created_at' => now()->subDays(2)])->save();

        $this->actingAs($this->admin);
        $this->get(route('admin.media.index'))->assertOk()->assertSee('Storage used');

        $this->post(route('admin.media.sync'))->assertSessionHas('success');
        $this->assertDatabaseHas('media', ['path' => 'courses/thumbnails/legacy.jpg', 'mediable_id' => $course->id, 'size' => 2048]);

        $this->post(route('admin.media.cleanup'))->assertSessionHas('success');
        $this->assertDatabaseMissing('media', ['path' => 'lessons/pdfs/abandoned.pdf']);
        Storage::disk('public')->assertMissing('lessons/pdfs/abandoned.pdf');
        Storage::disk('public')->assertExists('courses/thumbnails/legacy.jpg');
    }

    public function test_media_sync_command_runs(): void
    {
        $this->makeCourse(['thumbnail' => 'courses/thumbnails/cmd.jpg']);
        Storage::disk('public')->put('courses/thumbnails/cmd.jpg', 'img');

        $this->artisan('lms:media-sync')->assertSuccessful();
        $this->assertDatabaseHas('media', ['path' => 'courses/thumbnails/cmd.jpg']);
    }

    /* ---------- Enrollment (powers dashboard + counts) ---------- */

    public function test_admin_can_enroll_and_remove_students_respecting_capacity(): void
    {
        $course = $this->makeCourse(['max_students' => 1]);
        $second = $this->makeUser('student', $this->org);
        $this->actingAs($this->admin);

        $this->get(route('admin.courses.students', $course))->assertOk()->assertSee($this->student->name);

        $this->post(route('admin.courses.enroll', $course), ['user_ids' => [$this->student->id, $second->id]])
            ->assertSessionHasErrors('user_ids');

        $this->post(route('admin.courses.enroll', $course), ['user_ids' => [$this->student->id]])
            ->assertSessionHas('success');
        $enrollment = Enrollment::where('course_id', $course->id)->firstOrFail();
        $this->assertSame($this->admin->id, $enrollment->enrolled_by);

        $this->patch(route('admin.courses.enrollments.update', [$course, $enrollment]), ['status' => 'completed'])->assertSessionHas('success');
        $this->assertNotNull($enrollment->fresh()->completed_at);

        $this->delete(route('admin.courses.enrollments.destroy', [$course, $enrollment]))->assertSessionHas('success');
        $this->assertDatabaseCount('enrollments', 0);
    }

    public function test_cannot_enroll_a_student_from_another_organization(): void
    {
        $course = $this->makeCourse();
        $outsider = $this->makeUser('student', Organization::create(['name' => 'Other']));

        $this->actingAs($this->admin)
            ->post(route('admin.courses.enroll', $course), ['user_ids' => [$outsider->id]])
            ->assertSessionHasErrors('user_ids.0');
    }
}
