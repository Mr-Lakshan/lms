<?php

namespace App\Livewire;

use Livewire\Component;
use Livewire\WithFileUploads;
use App\Models\Course;
use App\Models\User;
use App\Services\MediaService;
use Illuminate\Support\Str;

class CreateCourse extends Component
{
    // 🧠 Learning: WithFileUploads trait enables file upload functionality
    use WithFileUploads;

    // Course Basic Info
    public $title = '';
    public $description = '';
    public $thumbnail;
    public $level = 'beginner';
    public $status = 'draft';
    public $price = 0;
    public $duration_hours;
    public $max_students;
    
    // Additional fields
    public $meta_description = '';
    public $tags = '';

    // Assigned teacher (org admin or teacher in the same organization)
    public $teacher_id;

    // 🧠 Learning: Validation rules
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

    // 🧠 Learning: Custom validation messages
    protected $messages = [
        'title.required' => 'Course title is required.',
        'title.min' => 'Title must be at least 3 characters.',
        'description.required' => 'Course description is required.',
        'description.min' => 'Description must be at least 10 characters.',
        'thumbnail.image' => 'Thumbnail must be an image file.',
        'thumbnail.max' => 'Thumbnail size cannot exceed 2MB.',
        'teacher_id.required' => 'Please choose a teacher for this course.',
    ];

    // 🧠 Learning: Real-time validation as user types
    public function updated($propertyName)
    {
        // Validate only the field that was updated
        $this->validateOnly($propertyName);
    }

    // 🧠 Learning: Remove uploaded thumbnail
    public function removeThumbnail()
    {
        $this->thumbnail = null;
    }

    // 🧠 Learning: Save course
    public function mount()
    {
        abort_unless(auth()->user()->hasPermission('courses.create'), 403, 'Your role doesn\'t allow creating courses.');
        // Default: a teacher creating a course teaches it; an admin picks (defaults to themselves).
        $this->teacher_id = auth()->id();
    }

    public function save(MediaService $media)
    {
        abort_unless(auth()->user()->hasPermission('courses.create'), 403);
        $validated = $this->validate();

        if (! $this->assertValidTeacher()) {
            return;
        }
        // Without "Publish courses" a new course stays a draft.
        if (! auth()->user()->hasPermission('courses.publish')) {
            $validated['status'] = 'draft';
        }

        try {
            $thumbnailPath = $this->thumbnail
                ? $media->store($this->thumbnail, 'courses/thumbnails', 'course_thumbnail')
                : null;

            $course = Course::create([
                'organization_id' => auth()->user()->organization_id,
                'teacher_id' => (int) $this->teacher_id,
                'title' => $validated['title'],
                // slug is generated (and made unique) by the Course model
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

            $media->assign($thumbnailPath, $course);

            session()->flash('success', 'Course created successfully! Now add chapters and lessons.');

            return redirect()->route('admin.courses.content', $course);
        } catch (\Exception $e) {
            report($e);
            session()->flash('error', 'Failed to create course: ' . $e->getMessage());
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
        return view('livewire.create-course', [
            'teachers' => $this->teacherOptions(),
        ]);
    }
}