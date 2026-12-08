<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class Chapter extends Model
{
    use HasFactory;

    protected $fillable = [
        'course_id',
        'title',
        'description',
        'order',
        'is_published',
    ];

    protected $casts = [
        'is_published' => 'boolean',
    ];

    // Chapter belongs to ONE course
    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    // Chapter has MANY lessons
    public function lessons()
    {
        return $this->hasMany(Lesson::class)->orderBy('order');
    }

    // Get total duration of all lessons in this chapter
    public function getTotalDurationAttribute()
    {
        return $this->lessons->sum('duration_minutes');
    }
}