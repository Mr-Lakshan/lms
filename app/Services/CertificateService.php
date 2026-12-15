<?php

namespace App\Services;

use App\Models\Certificate;
use App\Models\Enrollment;
use App\Models\QuizAttempt;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class CertificateService
{
    /** Issue the certificate for a completed enrollment (only once per student and course). */
    public function issue(Enrollment $enrollment): Certificate
    {
        $enrollment->loadMissing('user', 'course.organization');

        $existing = Certificate::where('user_id', $enrollment->user_id)
            ->where('course_id', $enrollment->course_id)
            ->first();

        if ($existing) {
            return $existing;
        }

        $certificate = DB::transaction(function () use ($enrollment) {
            $course = $enrollment->course;

            return Certificate::create([
                'user_id' => $enrollment->user_id,
                'course_id' => $course->id,
                'organization_id' => $course->organization_id,
                'enrollment_id' => $enrollment->id,
                'certificate_number' => $this->newNumber(),
                'verification_code' => $this->newCode(),
                'student_name' => $enrollment->user->name,
                'course_title' => $course->title,
                'organization_name' => $course->organization?->name,
                'score' => $this->courseScore($enrollment),
                'issued_at' => $enrollment->completed_at ?? now(),
            ]);
        });

        $enrollment->user?->notify(new \App\Notifications\CertificateIssuedNotification($certificate));

        return $certificate;
    }

    /** Average of the student's best score in each quiz of the course, or null. */
    public function courseScore(Enrollment $enrollment): ?float
    {
        $best = QuizAttempt::where('user_id', $enrollment->user_id)
            ->where('status', 'graded')
            ->whereHas('quiz', fn ($q) => $q->where('course_id', $enrollment->course_id))
            ->selectRaw('quiz_id, MAX(percentage) as best')
            ->groupBy('quiz_id')
            ->pluck('best');

        return $best->isEmpty() ? null : round((float) $best->avg(), 2);
    }

    public function pdf(Certificate $certificate)
    {
        $certificate->loadMissing('organization');
        $organization = $certificate->organization;

        return Pdf::loadView('certificates.pdf', [
            'certificate' => $certificate,
            'organization' => $organization,
            'logo' => $this->logoDataUri($organization?->logo),
            'primary' => $this->safeColor($organization?->primary_color, '#7E513B'),
            'secondary' => $this->safeColor($organization?->secondary_color, '#B08470'),
        ])->setPaper('a4', 'landscape');
    }

    public function filename(Certificate $certificate): string
    {
        return 'certificate-' . Str::slug($certificate->course_title) . '-' . $certificate->certificate_number . '.pdf';
    }

    private function newNumber(): string
    {
        do {
            $number = 'CERT-' . now()->format('Y') . '-' . strtoupper(Str::random(8));
        } while (Certificate::where('certificate_number', $number)->exists());

        return $number;
    }

    private function newCode(): string
    {
        do {
            $code = strtolower(Str::random(20));
        } while (Certificate::where('verification_code', $code)->exists());

        return $code;
    }

    /** dompdf can't fetch URLs, so embed the logo. SVG logos are skipped. */
    private function logoDataUri(?string $path): ?string
    {
        if (! $path || ! Storage::disk('public')->exists($path)) {
            return null;
        }

        $mime = Storage::disk('public')->mimeType($path);
        if (! in_array($mime, ['image/png', 'image/jpeg', 'image/gif', 'image/webp'], true)) {
            return null;
        }

        return 'data:' . $mime . ';base64,' . base64_encode(Storage::disk('public')->get($path));
    }

    private function safeColor(?string $color, string $fallback): string
    {
        return $color && preg_match('/^#([0-9A-Fa-f]{3}|[0-9A-Fa-f]{6})$/', $color) ? $color : $fallback;
    }
}
