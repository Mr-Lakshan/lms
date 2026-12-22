<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A plan a student can buy to unlock all (or selected) courses for a period. */
class SubscriptionPlan extends Model
{
    public const INTERVALS = [1 => 'Monthly', 3 => 'Every 3 months', 6 => 'Every 6 months', 12 => 'Yearly'];

    protected $fillable = ['organization_id', 'name', 'description', 'price', 'interval_months', 'access', 'is_active', 'sort'];

    protected $casts = ['price' => 'decimal:2', 'interval_months' => 'integer', 'is_active' => 'boolean'];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function courses()
    {
        return $this->belongsToMany(Course::class, 'subscription_plan_course');
    }

    public function subscriptions()
    {
        return $this->hasMany(Subscription::class);
    }

    public function coversAllCourses(): bool
    {
        return $this->access === 'all';
    }

    public function covers(Course $course): bool
    {
        return $course->organization_id === $this->organization_id
            && ($this->coversAllCourses() || $this->courses()->whereKey($course->id)->exists());
    }

    public function intervalLabel(): string
    {
        return self::INTERVALS[$this->interval_months] ?? "Every {$this->interval_months} months";
    }

    /** "per month", "per 3 months", "per year" */
    public function perLabel(): string
    {
        return match ($this->interval_months) {
            1 => 'per month',
            12 => 'per year',
            default => "per {$this->interval_months} months",
        };
    }
}
