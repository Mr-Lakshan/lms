<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Str;

class Organization extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'slug',
        'email',
        'phone',
        'logo',
        'address',
        'license_key',
        'status',
        'license_expires_at',

        // Branding
        'primary_color',
        'secondary_color',

        // Email / SMTP
        'mail_host',
        'mail_port',
        'mail_username',
        'mail_password',
        'mail_encryption',
        'mail_from_address',
        'mail_from_name',
        'certificate_signatory_name',
        'certificate_signatory_title',
    ];

    protected $casts = [
        'license_expires_at' => 'datetime',
        'mail_password' => 'encrypted',
        'custom_domain_verified_at' => 'datetime',
    ];

    /**
     * Full URL to the organization logo, or null.
     */
    public function getLogoUrlAttribute()
    {
        return $this->logo ? \Illuminate\Support\Facades\Storage::url($this->logo) : null;
    }

    /**
     * Brand colors with sensible fallbacks (brown / tan palette).
     */
    public function getBrandPrimaryAttribute()
    {
        return $this->primary_color ?: '#7E513B';
    }

    public function getBrandSecondaryAttribute()
    {
        return $this->secondary_color ?: '#B08470';
    }

    // Relationships
    public function users()
    {
        return $this->hasMany(User::class);
    }

    public function courses()
    {
        return $this->hasMany(Course::class);
    }

    public function media()
    {
        return $this->hasMany(Media::class);
    }

    /** Total tracked storage in bytes. */
    public function storageUsed(): int
    {
        return (int) $this->media()->sum('size');
    }

    /** Has the organization filled in its own SMTP server? */
    public function hasCustomMailer(): bool
    {
        return ! empty($this->mail_host);
    }

    // Helper Methods
    public function isActive()
    {
        return $this->status === 'active' && 
               ($this->license_expires_at === null || $this->license_expires_at->isFuture());
    }

    public static function generateLicenseKey()
    {
        return 'LMS-' . strtoupper(Str::random(16));
    }

    // Auto-generate slug
    protected static function boot()
    {
        parent::boot();

        static::creating(function ($organization) {
            if (empty($organization->slug)) {
                $organization->slug = Str::slug($organization->name);
            }
            if (empty($organization->license_key)) {
                $organization->license_key = self::generateLicenseKey();
            }
        });
    }
}