<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A student's prepaid plan period. Renewing extends ends_at. */
class Subscription extends Model
{
    protected $fillable = ['organization_id', 'user_id', 'subscription_plan_id', 'plan_name', 'starts_at', 'ends_at', 'cancelled_at', 'reminder_sent_at'];

    protected $casts = ['starts_at' => 'datetime', 'ends_at' => 'datetime', 'cancelled_at' => 'datetime', 'reminder_sent_at' => 'datetime'];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function isActive(): bool
    {
        return $this->cancelled_at === null && now()->lessThan($this->ends_at);
    }

    /** active | expired | cancelled */
    public function status(): string
    {
        return match (true) {
            $this->cancelled_at !== null => 'cancelled',
            now()->greaterThanOrEqualTo($this->ends_at) => 'expired',
            default => 'active',
        };
    }

    public function scopeActive($query)
    {
        return $query->whereNull('cancelled_at')->where('ends_at', '>', now());
    }

    public function covers(Course $course): bool
    {
        return $this->isActive() && $this->plan && $this->plan->covers($course);
    }
}
