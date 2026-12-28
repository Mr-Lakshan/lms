<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithFileUploads;
use App\Models\Course;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Support\Facades\Storage;

class EditCourse extends Component
{
    use WithFileUploads;

    // 🧠 Learning: Course ID to edit
    public $courseId;
    public $course;

    // Form fields
    public $title = '';
    public $description = '';
    public $thumbnail;
    public $existingThumbnail;
    public $level = 'beginner';
    public $status = 'draft';
    public $price = 0;
    public $duration_hours;
    public $max_students;
    public $meta_description = '';
    public $tags = '';

    // Assigned teacher (org admin or teacher in the same organization)
    public $teacher_id;

    protected $rules = [
        'title' => 'required|min:3|max:255',
        'description' => 'required|min:10',
        'thumbnail' => 'nullable|image|max:2048',
        'level' => 'required|in:beginner,intermediate,advanced',
        'status' => 'required|in:draft,published,archived',
        'price' => 'nullable|numeric|min:0',
        'duration_hours' => 'nullable|integer|min:1',
        'max_students' => 'nullable|integer|min:1',
        'meta_description' => 'nullable|max:160',
        'tags' => 'nullable|string',
        'teacher_id' => 'required|integer',
    ];

    protected $messages = [
        'title.required' => 'Course title is required.',
        'title.min' => 'Title must be at least 3 characters.',
        'description.required' => 'Course description is required.',
        'description.min' => 'Description must be at least 10 characters.',
        'thumbnail.image' => 'Thumbnail must be an image file.',
        'thumbnail.max' => 'Thumbnail size cannot exceed 2MB.',
        'teacher_id.required' => 'Please choose a teacher for this course.',
    ];

    // 🧠 Learning: mount() runs when component loads
    public function mount($courseId)
    {
        $this->courseId = $courseId;
        $this->course = Course::findOrFail($courseId);

        // Check permission
        if (! $this->course->isManageableBy(auth()->user())) {
            abort(403, 'Unauthorized action.');
        }

        // Populate form fields
        $this->title = $this->course->title;
        $this->description = $this->course->description;
        $this->existingThumbnail = $this->course->thumbnail;
        $this->level = $this->course->level;
        $this->status = $this->course->status;
        $this->price = $this->course->price;
        $this->duration_hours = $this->course->duration_hours;
        $this->max_students = $this->course->max_students;
        $this->meta_description = $this->course->meta_description;
        $this->tags = $this->course->tags ? implode(', ', $this->course->tags) : '';
        $this->teacher_id = $this->course->teacher_id;
    }

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName);
    }

    // Remove new thumbnail
    public function removeThumbnail()
    {
        $this->thumbnail = null;
    }

    // Remove existing thumbnail
    public function removeExistingThumbnail(MediaService $media)
    {
        if ($this->existingThumbnail) {
            $media->delete($this->existingThumbnail);
            $this->course->update(['thumbnail' => null]);
            $this->existingThumbnail = null;
        }
    }

    public function update(MediaService $media)
    {
        $validated = $this->validate();
        // Without "Publish courses" the status can't be changed.
        if (! auth()->user()->hasPermission('courses.publish')) {
            $validated['status'] = $this->course->status;
        }

        if (! $this->assertValidTeacher()) {
            return;
        }

        try {
            $thumbnailPath = $this->existingThumbnail;

            if ($this->thumbnail) {
                $media->delete($this->existingThumbnail);
                $thumbnailPath = $media->store($this->thumbnail, 'courses/thumbnails', 'course_thumbnail', $this->course);
            }

            $this->course->update([
                'teacher_id' => (int) $this->teacher_id,
                'title' => $validated['title'],
                'description' => $validated['description'],
                'thumbnail' => $thumbnailPath,
                'level' => $validated['level'],
                'status' => $validated['status'],
                'price' => $validated['price'] ?: 0,
                'duration_hours' => $validated['duration_hours'] ?: null,
                'max_students' => $validated['max_students'] ?: null,
                'meta_description' => $validated['meta_description'],
                'tags' => $this->cleanTags(),
            ]);

            session()->flash('success', 'Course updated successfully!');

            return redirect()->route('admin.courses.index');
        } catch (\Exception $e) {
            report($e);
            session()->flash('error', 'Failed to update course: ' . $e->getMessage());
        }
    }

    /** Users who can be assigned as teacher of a course in this organization. */
    protected function teacherOptions()
    {
        // A teacher can only create/edit courses taught by themselves (unless they may manage all courses).
        if (auth()->user()->isTeacher() && ! auth()->user()->hasPermission('courses.manage_all')) {
            return User::whereKey(auth()->id())->get(['id', 'name', 'role']);
        }

        return User::where('organization_id', auth()->user()->organization_id)
            ->whereIn('role', ['teacher', 'org_admin'])
            ->where('is_active', true)
            ->orderByRaw("CASE WHEN role = 'teacher' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get(['id', 'name', 'role']);
    }

    protected function assertValidTeacher(): bool
    {
        $valid = $this->teacherOptions()->pluck('id')->map(fn ($id) => (int) $id)->contains((int) $this->teacher_id);

        if (! $valid) {
            $this->addError('teacher_id', 'Please choose a teacher from your organization.');
        }

        return $valid;
    }

    protected function cleanTags(): ?array
    {
        $tags = collect(explode(',', (string) $this->tags))
            ->map(fn ($t) => trim($t))
            ->filter()
            ->unique()
            ->values()
            ->all();

        return $tags ?: null;
    }

    public function render()
    {
        return view('livewire.edit-course', [
            'teachers' => $this->teacherOptions(),
        ]);
    }
}