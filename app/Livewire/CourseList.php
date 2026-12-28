<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithPagination;
use App\Models\Course;
use App\Services\CourseDuplicator;
use App\Services\MediaService;

class CourseList extends Component
{
    use WithPagination;

    public $search = '';
    public $status = '';
    public $level = '';
    
    // 🧠 Learning: Property for delete confirmation
    public $confirmingDeletion = false;
    public $courseToDelete = null;

    public function updatingSearch()
    {
        $this->resetPage();
    }

    public function updatingStatus()
    {
        $this->resetPage();
    }

    public function updatingLevel()
    {
        $this->resetPage();
    }

    // 🧠 Learning: Confirm deletion (show modal)
    public function confirmDelete($courseId)
    {
        $this->courseToDelete = $courseId;
        $this->confirmingDeletion = true;
    }

    // 🧠 Learning: Cancel deletion
    public function cancelDelete()
    {
        $this->confirmingDeletion = false;
        $this->courseToDelete = null;
    }

    // 🧠 Learning: Delete course
    public function deleteCourse()
    {
        try {
            abort_unless(auth()->user()->hasPermission('courses.delete'), 403, 'Your role doesn\'t allow deleting courses.');
            $course = Course::findOrFail($this->courseToDelete);

            // Same organization, and (for teachers) a course they manage
            if (! $course->isManageableBy(auth()->user())) {
                session()->flash('error', 'Unauthorized action.');
                return;
            }

            // Delete thumbnail if exists
            app(MediaService::class)->delete($course->thumbnail);

            // Delete course
            $course->delete();
            \App\Support\ActivityLog::record('course.deleted', $course, "Deleted course \"{$course->title}\"");

            // Reset properties
            $this->confirmingDeletion = false;
            $this->courseToDelete = null;

            // Flash success message
            session()->flash('success', 'Course deleted successfully!');

        } catch (\Exception $e) {
            session()->flash('error', 'Failed to delete course: ' . $e->getMessage());
        }
    }

    // Duplicate a course with all chapters, lessons, quizzes, questions and files.
    public function duplicateCourse($courseId, CourseDuplicator $duplicator)
    {
        abort_unless(auth()->user()->hasPermission('courses.create'), 403, 'Your role doesn\'t allow creating courses.');
        $course = Course::manageableBy(auth()->user())->find($courseId);

        if (! $course) {
            session()->flash('error', 'Course not found.');
            return;
        }

        try {
            $copy = $duplicator->duplicate($course);
            session()->flash('success', "Course duplicated as \"{$copy->title}\" (saved as draft).");
        } catch (\Throwable $e) {
            report($e);
            session()->flash('error', 'Failed to duplicate course: ' . $e->getMessage());
        }
    }

    public function render()
    {
        $query = Course::with(['teacher', 'organization'])
            ->withCount(['chapters', 'enrollments'])
            ->manageableBy(auth()->user()); // teachers only see the courses they teach

        if ($this->search) {
            $query->where('title', 'like', '%' . $this->search . '%');
        }

        if ($this->status) {
            $query->where('status', $this->status);
        }

        if ($this->level) {
            $query->where('level', $this->level);
        }

        $courses = $query->latest()->paginate(10);

        return view('livewire.course-list', [
            'courses' => $courses,
        ]);
    }
}