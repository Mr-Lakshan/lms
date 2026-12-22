<?php

namespace App\Models;

use App\Support\Money;
use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = [
        'organization_id', 'user_id', 'purpose', 'course_id', 'subscription_plan_id', 'subscription_id',
        'description', 'amount', 'tax', 'total', 'currency', 'gateway', 'gateway_order_id', 'gateway_payment_id',
        'status', 'paid_at', 'refunded_at', 'refund_id', 'failure_reason',
    ];

    protected $casts = [
        'amount' => 'decimal:2', 'tax' => 'decimal:2', 'total' => 'decimal:2',
        'paid_at' => 'datetime', 'refunded_at' => 'datetime',
    ];

    public function organization()
    {
        return $this->belongsTo(Organization::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function course()
    {
        return $this->belongsTo(Course::class);
    }

    public function plan()
    {
        return $this->belongsTo(SubscriptionPlan::class, 'subscription_plan_id');
    }

    public function subscription()
    {
        return $this->belongsTo(Subscription::class);
    }

    public function invoice()
    {
        return $this->hasOne(Invoice::class);
    }

    public function isPaid(): bool
    {
        return $this->status === 'paid';
    }

    public function formattedTotal(): string
    {
        return Money::format($this->total, $this->currency);
    }

    public function statusLabel(): string
    {
        return ['pending' => 'Not completed', 'paid' => 'Paid', 'failed' => 'Failed', 'refunded' => 'Refunded'][$this->status] ?? ucfirst($this->status);
    }

    public function statusClasses(): string
    {
        return ['paid' => 'bg-green-100 text-green-800', 'failed' => 'bg-red-100 text-red-700', 'refunded' => 'bg-violet-100 text-violet-800'][$this->status] ?? 'bg-gray-100 text-gray-700';
    }

    public function gatewayName(): string
    {
        return ['razorpay' => 'Razorpay', 'stripe' => 'Stripe'][$this->gateway] ?? ucfirst((string) $this->gateway);
    }
}
