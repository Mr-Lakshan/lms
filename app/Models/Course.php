<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Course extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'organization_id',
        'teacher_id',
        'title',
        'slug',
        'description',
        'thumbnail',
        'level',
        'status',
        'duration_hours',
        'max_students',
        'price',
        'meta_description',
        'tags',
    ];

    protected $casts = [
        'tags' => 'array',
        'price' => 'decimal:2',
        'forum_enabled' => 'boolean',
    ];

    /* ==================== RELATIONSHIPS ==================== */

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function teacher()
    {
        return $this->belongsTo(User::class, 'teacher_id');
    }

    public function chapters()
    {
        return $this->hasMany(Chapter::class)->orderBy('order');
    }

    public function lessons()
    {
        return $this->hasManyThrough(Lesson::class, Chapter::class);
    }

    public function enrollments()
    {
        return $this->hasMany(Enrollment::class);
    }

    public function students()
    {
        return $this->belongsToMany(User::class, 'enrollments')
            ->withPivot(['status', 'progress_percentage', 'enrolled_at', 'completed_at'])
            ->withTimestamps();
    }

    /** Every quiz in this course (lesson quizzes and course-level quizzes). */
    public function allQuizzes()
    {
        return $this->hasMany(Quiz::class);
    }

    /** Course-level quizzes only (e.g. a final exam) — not attached to a lesson. */
    public function liveClasses()
    {
        return $this->hasMany(LiveClass::class);
    }

    public function forumTopics()
    {
        return $this->hasMany(ForumTopic::class);
    }

    public function assignments()
    {
        return $this->hasMany(Assignment::class);
    }

    public function courseQuizzes()
    {
        return $this->hasMany(Quiz::class)->whereNull('lesson_id')->orderBy('id');
    }

    public function media()
    {
        return $this->morphMany(Media::class, 'mediable');
    }

    public function certificates()
    {
        return $this->hasMany(Certificate::class);
    }

    /** Published chapters with their published lessons, in order (what students see). */
    public function publishedChapters()
    {
        return $this->hasMany(Chapter::class)
            ->where('is_published', true)
            ->orderBy('order')
            ->with(['lessons' => fn ($q) => $q->where('is_published', true)->orderBy('order')]);
    }

    /**
     * Who may edit this course, its content, quizzes and see its students:
     * org admins of the organization, and the course's own teacher.
     */
    public function isManageableBy(?User $user): bool
    {
        if (! $user || $user->organization_id !== $this->organization_id) {
            return false;
        }

        return $user->isOrgAdmin() || ($user->isTeacher() && ((int) $this->teacher_id === (int) $user->id || $user->hasPermission('courses.manage_all')));
    }

    /** Courses a user may manage (all of the org for admins, own courses for teachers). */
    public function scopeManageableBy($query, User $user)
    {
        return $query->where('organization_id', $user->organization_id)
            ->when($user->isTeacher() && ! $user->hasPermission('courses.manage_all'), fn ($q) => $q->where('teacher_id', $user->id))
            ->when(! $user->isTeacher() && ! $user->isOrgAdmin(), fn ($q) => $q->whereRaw('1 = 0'));
    }

    public function isFree(): bool
    {
        return (float) $this->price <= 0;
    }

    /* ==================== EVENTS ==================== */

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($course) {
            if (empty($course->slug)) {
                $course->slug = static::uniqueSlug($course->title);
            }
        });
    }

    /**
     * Build a slug that is unique across all courses, including soft-deleted ones
     * (the database unique index covers those too).
     */
    public static function uniqueSlug(string $title, ?int $ignoreId = null): string
    {
        $base = Str::slug($title) ?: 'course';
        $slug = $base;
        $i = 2;

        while (static::withTrashed()
            ->where('slug', $slug)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', $ignoreId))
            ->exists()) {
            $slug = "{$base}-{$i}";
            $i++;
        }

        return $slug;
    }

    /* ==================== HELPERS ==================== */

    public function isPublished()
    {
        return $this->status === 'published';
    }

    public function getTotalLessonsAttribute()
    {
        return $this->chapters->sum(function ($chapter) {
            return $chapter->lessons->count();
        });
    }

    public function getThumbnailUrlAttribute()
    {
        return $this->thumbnail ? \Illuminate\Support\Facades\Storage::url($this->thumbnail) : null;
    }

    public function isFull(): bool
    {
        return $this->max_students && $this->enrollments()->where('status', '!=', 'dropped')->count() >= $this->max_students;
    }

    public function subscriptionPlans()
    {
        return $this->belongsToMany(SubscriptionPlan::class, 'subscription_plan_course');
    }
}
