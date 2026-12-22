<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Media extends Model
{
    protected $table = 'media';

    public const COLLECTIONS = [
        'course_thumbnail' => 'Course thumbnails',
        'lesson_video' => 'Lesson videos',
        'lesson_pdf' => 'Lesson PDFs',
        'lesson_image' => 'Lesson images',
        'question_image' => 'Question images',
        'logo' => 'Logos',
        'avatar' => 'Profile photos',
        'live_recording' => 'Class recordings',
    ];

    protected $fillable = [
        'organization_id',
        'uploaded_by',
        'mediable_type',
        'mediable_id',
        'collection',
        'disk',
        'path',
        'original_name',
        'mime_type',
        'size',
        'original_size',
        'width',
        'height',
    ];

    protected $casts = [
        'size' => 'integer',
        'original_size' => 'integer',
        'width' => 'integer',
        'height' => 'integer',
    ];

    public function mediable()
    {
        return $this->morphTo();
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function uploader()
    {
        return $this->belongsTo(User::class, 'uploaded_by');
    }

    public function getUrlAttribute()
    {
        return Storage::disk($this->disk)->url($this->path);
    }

    public function getFormattedSizeAttribute()
    {
        return static::formatBytes($this->size);
    }

    public function getCollectionLabelAttribute()
    {
        return self::COLLECTIONS[$this->collection] ?? ucfirst(str_replace('_', ' ', $this->collection));
    }

    public function isImage(): bool
    {
        return str_starts_with((string) $this->mime_type, 'image/');
    }

    public function existsOnDisk(): bool
    {
        return Storage::disk($this->disk)->exists($this->path);
    }

    public static function formatBytes($bytes, $precision = 1): string
    {
        $bytes = (float) $bytes;
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];
        for ($i = 0; $bytes >= 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, $precision) . ' ' . $units[$i];
    }
}
