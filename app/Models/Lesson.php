<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;

class Lesson extends Model
{
    use HasFactory;

    protected $fillable = [
        'chapter_id',
        'title',
        'content_type',
        'content',
        'video_url',
        'external_url',
        'attachment',
        'duration_minutes',
        'order',
        'is_free',
        'is_published',

        // 🆕 New file upload fields
        'pdf_file',
        'video_file',
        'images',
        'pdf_size',
        'video_size',
        'images_size',
    ];

    protected $casts = [
        'is_free' => 'boolean',
        'is_published' => 'boolean',
        'images' => 'array', // 🆕 Auto convert JSON to array
        'duration_minutes' => 'integer',
        'order' => 'integer',
        'pdf_size' => 'integer',
        'video_size' => 'integer',
        'images_size' => 'integer',
    ];

    /* ==================== RELATIONSHIPS ==================== */

    /**
     * Lesson belongs to ONE chapter
     */
    public function chapter()
    {
        return $this->belongsTo(Chapter::class);
    }

    /* ==================== EXISTING HELPER METHODS ==================== */

    /**
     * Helper: Check if lesson is video
     */
    public function isVideo()
    {
        return $this->content_type === 'video';
    }

    /**
     * Helper: Check if lesson is text
     */
    public function isText()
    {
        return $this->content_type === 'text';
    }

    /**
     * Helper: Check if lesson is PDF
     */
    public function isPdf()
    {
        return $this->content_type === 'pdf';
    }

    /**
     * Helper: Check if lesson is quiz
     */
    public function isQuiz()
    {
        return $this->content_type === 'quiz';
    }

    /**
     * Helper: Check if lesson is an assignment
     */
    public function isAssignment()
    {
        return $this->content_type === 'assignment';
    }

    /**
     * Helper: Check if lesson is an external link
     */
    public function isLink()
    {
        return $this->content_type === 'link';
    }

    /**
     * Human label for the lesson type.
     */
    public function getTypeLabelAttribute()
    {
        return config('lms.lesson_types.' . $this->content_type, ucfirst((string) $this->content_type));
    }

    /**
     * Convert a YouTube / Vimeo page URL into an embeddable player URL (or null).
     */
    public static function toEmbedUrl(?string $url): ?string
    {
        if (! $url) {
            return null;
        }

        if (str_contains($url, 'youtube.com') || str_contains($url, 'youtu.be')) {
            if (preg_match('/(?:youtube\.com\/(?:[^\/]+\/.+\/|(?:v|e(?:mbed)?|shorts)\/|.*[?&]v=)|youtu\.be\/)([^"&?\/\s]{11})/', $url, $m)) {
                return 'https://www.youtube.com/embed/' . $m[1];
            }
        } elseif (str_contains($url, 'vimeo.com')) {
            if (preg_match('/vimeo\.com\/(?:video\/)?(\d+)/', $url, $m)) {
                return 'https://player.vimeo.com/video/' . $m[1];
            }
        }

        return null;
    }

    public function getEmbedUrlAttribute()
    {
        return static::toEmbedUrl($this->video_url);
    }

    /**
     * Helper: Get formatted duration (e.g., "1h 30m")
     */
    public function getFormattedDurationAttribute()
    {
        if (!$this->duration_minutes) {
            return 'N/A';
        }

        $hours = floor($this->duration_minutes / 60);
        $minutes = $this->duration_minutes % 60;

        if ($hours > 0) {
            return $minutes > 0 ? "{$hours}h {$minutes}m" : "{$hours}h";
        }

        return "{$minutes}m";
    }

    /* ==================== 🆕 FILE URL ACCESSORS ==================== */

    /**
     * Get full URL for PDF file
     */
    public function getPdfUrlAttribute()
    {
        return $this->pdf_file ? Storage::url($this->pdf_file) : null;
    }

    /**
     * Get full URL for uploaded video file (not URL)
     */
    public function getVideoFileUrlAttribute()
    {
        return $this->video_file ? Storage::url($this->video_file) : null;
    }

    /**
     * Get full URL for legacy attachment field
     */
    public function getAttachmentUrlAttribute()
    {
        return $this->attachment ? Storage::url($this->attachment) : null;
    }

    /**
     * Get full URLs for all images
     */
    public function getImageUrlsAttribute()
    {
        if (!$this->images) {
            return [];
        }

        return collect($this->images)->map(function ($imagePath) {
            return Storage::url($imagePath);
        })->toArray();
    }

    /* ==================== 🆕 FILE SIZE HELPERS ==================== */

    /**
     * Get human readable PDF file size
     */
    public function getFormattedPdfSizeAttribute()
    {
        return $this->pdf_size ? $this->formatBytes($this->pdf_size * 1024) : null;
    }

    /**
     * Get human readable video file size
     */
    public function getFormattedVideoSizeAttribute()
    {
        return $this->video_size ? $this->formatBytes($this->video_size * 1024) : null;
    }

    /**
     * Get human readable images total size
     */
    public function getFormattedImagesSizeAttribute()
    {
        return $this->images_size ? $this->formatBytes($this->images_size * 1024) : null;
    }

    /**
     * Get human readable attachment size
     */
    public function getFormattedAttachmentSizeAttribute()
    {
        if (!$this->attachment || !Storage::disk('public')->exists($this->attachment)) {
            return null;
        }

        $size = Storage::disk('public')->size($this->attachment);
        return $this->formatBytes($size);
    }

    /**
     * Format bytes to human readable size
     * 
     * @param int $bytes
     * @param int $precision
     * @return string
     */
    private function formatBytes($bytes, $precision = 2)
    {
        $units = ['B', 'KB', 'MB', 'GB', 'TB'];

        for ($i = 0; $bytes > 1024 && $i < count($units) - 1; $i++) {
            $bytes /= 1024;
        }

        return round($bytes, $precision) . ' ' . $units[$i];
    }

    /* ==================== 🆕 FILE DELETION ==================== */

    /**
     * Delete all associated files when lesson is deleted
     */
    protected static function booted()
    {
        static::deleting(function ($lesson) {
            // Remove tracked media rows (files are removed below).
            Media::where('mediable_type', static::class)->where('mediable_id', $lesson->id)->delete();

            // Delete PDF file
            if ($lesson->pdf_file) {
                Storage::disk('public')->delete($lesson->pdf_file);
            }

            // Delete video file (uploaded, not URL)
            if ($lesson->video_file) {
                Storage::disk('public')->delete($lesson->video_file);
            }

            // Delete images
            if ($lesson->images) {
                foreach ($lesson->images as $image) {
                    Storage::disk('public')->delete($image);
                }
            }

            // Assignment files (the DB rows cascade, the files don't)
            $lesson->assignment?->delete();

            // Delete legacy attachment
            if ($lesson->attachment) {
                Storage::disk('public')->delete($lesson->attachment);
            }
        });
    }

    /* ==================== 🆕 FILE EXISTENCE CHECKS ==================== */

    /**
     * Check if lesson has PDF file
     */
    public function hasPdfFile()
    {
        return !empty($this->pdf_file) && Storage::disk('public')->exists($this->pdf_file);
    }

    /**
     * Check if lesson has uploaded video file
     */
    public function hasVideoFile()
    {
        return !empty($this->video_file) && Storage::disk('public')->exists($this->video_file);
    }

    /**
     * Check if lesson has video URL
     */
    public function hasVideoUrl()
    {
        return !empty($this->video_url);
    }

    /**
     * Check if lesson has any video (file or URL)
     */
    public function hasVideo()
    {
        return $this->hasVideoFile() || $this->hasVideoUrl();
    }

    /**
     * Check if lesson has images
     */
    public function hasImages()
    {
        return !empty($this->images) && count($this->images) > 0;
    }

    /**
     * Check if lesson has legacy attachment
     */
    public function hasAttachment()
    {
        return !empty($this->attachment) && Storage::disk('public')->exists($this->attachment);
    }

    /**
     * Check if lesson has any media files
     */
    public function hasMedia()
    {
        return $this->hasPdfFile()
            || $this->hasVideoFile()
            || $this->hasImages()
            || $this->hasAttachment();
    }

    /* ==================== 🆕 FILE COUNT HELPERS ==================== */

    /**
     * Get count of images
     */
    public function getImagesCountAttribute()
    {
        return $this->images ? count($this->images) : 0;
    }

    /**
     * Get total file count (PDF + Video + Images + Attachment)
     */
    public function getTotalFilesCountAttribute()
    {
        $count = 0;

        if ($this->hasPdfFile()) $count++;
        if ($this->hasVideoFile()) $count++;
        if ($this->hasAttachment()) $count++;
        $count += $this->images_count;

        return $count;
    }

    /* ==================== SCOPES ==================== */

    /**
     * Scope: Order lessons by order column
     */
    public function scopeOrdered($query)
    {
        return $query->orderBy('order');
    }

    /**
     * Scope: Only published lessons
     */
    public function scopePublished($query)
    {
        return $query->where('is_published', true);
    }

    /**
     * Scope: Only free lessons
     */
    public function scopeFree($query)
    {
        return $query->where('is_free', true);
    }

    /**
     * Scope: Filter by content type
     */
    public function scopeOfType($query, $type)
    {
        return $query->where('content_type', $type);
    }


    public function quiz()
    {
        return $this->hasOne(Quiz::class);
    }

    public function assignment()
    {
        return $this->hasOne(Assignment::class);
    }

    public function media()
    {
        return $this->morphMany(Media::class, 'mediable');
    }

    public function progress()
    {
        return $this->hasMany(LessonProgress::class);
    }

    /**
     * Check if lesson has quiz
     */
    public function hasQuiz()
    {
        return $this->quiz()->exists();
    }

    /** Phase 15: editor HTML with anything that can run code removed (see App\Support\SafeHtml). */
    public function getSafeContentAttribute(): string
    {
        return \App\Support\SafeHtml::clean($this->content);
    }
}
