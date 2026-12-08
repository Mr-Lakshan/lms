<?php

namespace App\Services;

use App\Models\Media;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Laravel\Facades\Image;

/**
 * Central place for every upload: stores the file, optimizes images,
 * and records a `media` row so storage can be measured per organization.
 */
class MediaService
{
    /** Image formats we re-encode. GIF (animation) and SVG are stored untouched. */
    private const OPTIMIZABLE = ['jpg', 'jpeg', 'png', 'webp'];

    public function disk(): string
    {
        return config('lms.uploads.disk', 'public');
    }

    /**
     * Store an uploaded file and return its path on the media disk.
     *
     * @param  string  $collection  course_thumbnail | lesson_video | lesson_pdf | lesson_image | question_image | logo
     */
    public function store(
        UploadedFile $file,
        string $directory,
        string $collection,
        ?Model $owner = null,
        ?int $organizationId = null
    ): string {
        $disk = $this->disk();
        $originalSize = (int) $file->getSize();
        $extension = strtolower($file->getClientOriginalExtension() ?: $file->extension() ?: 'bin');
        $width = $height = null;
        $path = null;

        if ($this->shouldOptimize($file, $extension)) {
            try {
                $image = Image::read($file->getRealPath());
                $maxWidth = config("lms.image_optimization.max_width.{$collection}", 1920);
                $image->scaleDown(width: $maxWidth);

                $quality = (int) config('lms.image_optimization.quality', 82);
                $encoded = match ($extension) {
                    'png' => $image->toPng(),
                    'webp' => $image->toWebp($quality),
                    default => $image->toJpeg($quality),
                };

                $candidate = rtrim($directory, '/') . '/' . Str::random(40) . '.' . ($extension === 'jpeg' ? 'jpg' : $extension);

                // Only keep the re-encoded version if it is actually smaller.
                if (strlen((string) $encoded) < $originalSize) {
                    Storage::disk($disk)->put($candidate, (string) $encoded);
                    $path = $candidate;
                }

                $width = $image->width();
                $height = $image->height();
            } catch (\Throwable $e) {
                Log::warning('Image optimization skipped: ' . $e->getMessage());
            }
        }

        if (! $path) {
            $path = $file->store($directory, $disk);

            // Original file kept as-is, so report its real dimensions.
            if (str_starts_with((string) $file->getMimeType(), 'image/')) {
                [$width, $height] = $this->dimensions($file->getRealPath());
            }
        }

        Media::create([
            'organization_id' => $organizationId ?? $this->guessOrganizationId($owner),
            'uploaded_by' => auth()->id(),
            'mediable_type' => $owner?->getMorphClass(),
            'mediable_id' => $owner?->getKey(),
            'collection' => $collection,
            'disk' => $disk,
            'path' => $path,
            'original_name' => Str::limit($file->getClientOriginalName(), 250, ''),
            'mime_type' => $file->getMimeType(),
            'size' => (int) Storage::disk($disk)->size($path),
            'original_size' => $originalSize,
            'width' => $width,
            'height' => $height,
        ]);

        return $path;
    }

    /**
     * Link already-stored files to the model that uses them
     * (uploads often happen before the model row exists).
     */
    public function assign(array|string|null $paths, Model $owner): void
    {
        $paths = array_values(array_filter((array) $paths));
        if (! $paths) {
            return;
        }

        Media::whereIn('path', $paths)->update([
            'mediable_type' => $owner->getMorphClass(),
            'mediable_id' => $owner->getKey(),
        ]);
    }

    /** Delete a file and its media row. Safe to call with null. */
    public function delete(?string $path): void
    {
        if (! $path) {
            return;
        }

        $media = Media::where('path', $path)->get();
        $disk = $media->first()->disk ?? $this->disk();

        Storage::disk($disk)->delete($path);
        Media::where('path', $path)->delete();
    }

    /** Copy a stored file (used when duplicating a course). Returns the new path or null. */
    public function copy(?string $path, string $directory, string $collection, ?Model $owner = null, ?int $organizationId = null): ?string
    {
        if (! $path) {
            return null;
        }

        $source = Media::where('path', $path)->first();
        $disk = $source->disk ?? $this->disk();

        if (! Storage::disk($disk)->exists($path)) {
            return null;
        }

        $extension = pathinfo($path, PATHINFO_EXTENSION);
        $newPath = rtrim($directory, '/') . '/' . Str::random(40) . ($extension ? '.' . $extension : '');
        Storage::disk($disk)->copy($path, $newPath);

        Media::create([
            'organization_id' => $organizationId ?? $source?->organization_id ?? $this->guessOrganizationId($owner),
            'uploaded_by' => auth()->id(),
            'mediable_type' => $owner?->getMorphClass(),
            'mediable_id' => $owner?->getKey(),
            'collection' => $collection,
            'disk' => $disk,
            'path' => $newPath,
            'original_name' => $source?->original_name ?? basename($path),
            'mime_type' => $source?->mime_type ?? Storage::disk($disk)->mimeType($newPath),
            'size' => (int) Storage::disk($disk)->size($newPath),
            'original_size' => $source?->original_size,
            'width' => $source?->width,
            'height' => $source?->height,
        ]);

        return $newPath;
    }

    /**
     * Register a file that was uploaded before media tracking existed.
     * Returns true when a new row was created.
     */
    public function register(?string $path, string $collection, ?Model $owner, ?int $organizationId): bool
    {
        $disk = $this->disk();

        if (! $path || ! Storage::disk($disk)->exists($path) || Media::where('path', $path)->exists()) {
            return false;
        }

        $mime = Storage::disk($disk)->mimeType($path) ?: null;
        $width = $height = null;
        if ($mime && str_starts_with($mime, 'image/') && method_exists(Storage::disk($disk), 'path')) {
            [$width, $height] = $this->dimensions(Storage::disk($disk)->path($path));
        }

        Media::create([
            'organization_id' => $organizationId,
            'mediable_type' => $owner?->getMorphClass(),
            'mediable_id' => $owner?->getKey(),
            'collection' => $collection,
            'disk' => $disk,
            'path' => $path,
            'original_name' => basename($path),
            'mime_type' => $mime,
            'size' => (int) Storage::disk($disk)->size($path),
            'width' => $width,
            'height' => $height,
        ]);

        return true;
    }

    private function shouldOptimize(UploadedFile $file, string $extension): bool
    {
        return config('lms.image_optimization.enabled', true)
            && in_array($extension, self::OPTIMIZABLE, true)
            && str_starts_with((string) $file->getMimeType(), 'image/');
    }

    private function dimensions(?string $realPath): array
    {
        $info = $realPath ? @getimagesize($realPath) : false;

        return $info ? [$info[0], $info[1]] : [null, null];
    }

    private function guessOrganizationId(?Model $owner): ?int
    {
        if ($owner && isset($owner->organization_id)) {
            return $owner->organization_id;
        }

        return auth()->user()?->organization_id;
    }
}
