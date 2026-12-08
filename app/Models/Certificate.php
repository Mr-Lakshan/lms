<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Certificate extends Model
{
    protected $fillable = [
        'user_id',
        'course_id',
        'organization_id',
        'enrollment_id',
        'certificate_number',
        'verification_code',
        'student_name',
        'course_title',
        'organization_name',
        'score',
        'issued_at',
        'revoked_at',
    ];

    protected $casts = [
        'score' => 'decimal:2',
        'issued_at' => 'datetime',
        'revoked_at' => 'datetime',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class)->withTrashed();
    }

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function enrollment()
    {
        return $this->belongsTo(Enrollment::class);
    }

    public function isValid(): bool
    {
        return is_null($this->revoked_at);
    }

    /** Public page anyone can open to check the certificate is genuine. */
    public function getVerifyUrlAttribute(): string
    {
        return route('certificates.verify', $this->verification_code);
    }

    /** LinkedIn "Add licence or certification" link, pre-filled. */
    public function getLinkedinUrlAttribute(): string
    {
        return 'https://www.linkedin.com/profile/add?' . http_build_query([
            'startTask' => 'CERTIFICATION_NAME',
            'name' => $this->course_title,
            'organizationName' => $this->organization_name,
            'issueYear' => $this->issued_at->year,
            'issueMonth' => $this->issued_at->month,
            'certUrl' => $this->verify_url,
            'certId' => $this->certificate_number,
        ]);
    }

    public function scopeValid($query)
    {
        return $query->whereNull('revoked_at');
    }
}
