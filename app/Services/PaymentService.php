<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Organization;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\NewSaleNotification;
use App\Notifications\PaymentReceiptNotification;
use App\Payments\GatewayException;
use App\Payments\GatewayFactory;
use App\Payments\PaymentGateway;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Phase 13.3: buying courses and plans, confirming payments, invoices and refunds.
 * Money goes to each organization's own Razorpay / Stripe account.
 */
class PaymentService
{
    public function __construct(private ProgressService $progress)
    {
    }

    public function gateway(Organization $org): ?PaymentGateway
    {
        return GatewayFactory::for($org);
    }

    /** Split a price into amount + tax using the organization's tax settings. */
    public function pricing(Organization $org, float $price): array
    {
        $c = $org->paymentConfig();
        $rate = max(0.0, min(100.0, (float) ($c['tax_rate'] ?? 0)));
        $inclusive = (bool) ($c['prices_include_tax'] ?? true);

        if ($rate <= 0) {
            return ['amount' => round($price, 2), 'tax' => 0.0, 'total' => round($price, 2), 'rate' => 0.0];
        }
        if ($inclusive) {
            $amount = round($price / (1 + $rate / 100), 2);

            return ['amount' => $amount, 'tax' => round($price - $amount, 2), 'total' => round($price, 2), 'rate' => $rate];
        }
        $tax = round($price * $rate / 100, 2);

        return ['amount' => round($price, 2), 'tax' => $tax, 'total' => round($price + $tax, 2), 'rate' => $rate];
    }

    /* ---------------- Starting a payment ---------------- */

    public function startCourse(User $user, Course $course): Payment
    {
        $org = $user->organization;
        $existing = $this->progress->enrollmentFor($user, $course);

        $error = match (true) {
            $course->organization_id !== $user->organization_id || ! $user->isStudent() => 'This course is not available to you.',
            ! $course->isPublished() => 'This course is not open for enrollment.',
            $existing && $existing->grantsAccess() => 'You are already enrolled in this course.',
            $course->isFree() => 'This course is free. Just enroll.',
            $course->isFull() => 'This course is full.',
            ! $this->gateway($org) => 'Online payment is not available yet. Please contact your school.',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['payment' => $error]);
        }

        return $this->newPayment($user, 'course', (float) $course->price, 'Course: ' . $course->title, ['course_id' => $course->id]);
    }

    public function startPlan(User $user, SubscriptionPlan $plan): Payment
    {
        $error = match (true) {
            $plan->organization_id !== $user->organization_id || ! $user->isStudent() => 'This plan is not available to you.',
            ! $plan->is_active => 'This plan is no longer offered.',
            ! $this->gateway($user->organization) => 'Online payment is not available yet. Please contact your school.',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['payment' => $error]);
        }

        $renewing = $user->subscriptions()->active()->where('subscription_plan_id', $plan->id)->exists();

        return $this->newPayment($user, 'plan', (float) $plan->price,
            ($renewing ? 'Renewal: ' : 'Plan: ') . $plan->name . ' (' . strtolower($plan->intervalLabel()) . ')',
            ['subscription_plan_id' => $plan->id]);
    }

    private function newPayment(User $user, string $purpose, float $price, string $description, array $extra): Payment
    {
        $org = $user->organization;
        $p = $this->pricing($org, $price);

        return Payment::create($extra + [
            'organization_id' => $org->id,
            'user_id' => $user->id,
            'purpose' => $purpose,
            'description' => mb_substr($description, 0, 250),
            'amount' => $p['amount'],
            'tax' => $p['tax'],
            'total' => $p['total'],
            'currency' => $org->currencyCode(),
            'gateway' => $org->payment_gateway,
            'status' => 'pending',
        ]);
    }

    /** Create the provider order/session. Returns ['order_id', 'redirect_url'|null]. */
    public function begin(Payment $payment): array
    {
        $gateway = $this->gateway($payment->organization);
        if (! $gateway || $gateway->key() !== $payment->gateway) {
            throw ValidationException::withMessages(['payment' => 'Online payment is not available right now.']);
        }

        try {
            $result = $gateway->createCheckout($payment->loadMissing('user'), [
                'success' => route('payments.return', $payment),
                'cancel' => route('payments.cancel', $payment),
            ]);
        } catch (GatewayException $e) {
            report($e);
            $payment->update(['status' => 'failed', 'failure_reason' => mb_substr($e->getMessage(), 0, 500)]);
            throw ValidationException::withMessages(['payment' => 'The payment could not be started. Please try again or contact your school.']);
        }

        $payment->update(['gateway_order_id' => $result['order_id']]);

        return $result;
    }

    /* ---------------- Completing ---------------- */

    /**
     * Mark paid and deliver what was bought. Safe to call twice (browser return + webhook):
     * only the first call does anything. Returns true if this call completed it.
     */
    public function complete(Payment $payment, ?string $gatewayPaymentId): bool
    {
        $done = DB::transaction(function () use ($payment, $gatewayPaymentId) {
            $locked = Payment::whereKey($payment->id)->lockForUpdate()->first();
            if (! $locked || in_array($locked->status, ['paid', 'refunded'], true)) {
                return false;
            }

            $locked->forceFill([
                'status' => 'paid',
                'paid_at' => now(),
                'gateway_payment_id' => $gatewayPaymentId ?: $locked->gateway_payment_id,
                'failure_reason' => null,
            ])->save();

            $locked->purpose === 'course' ? $this->fulfilCourse($locked) : $this->fulfilPlan($locked);
            $this->createInvoice($locked);

            $payment->setRawAttributes($locked->fresh()->getAttributes(), true);

            return true;
        });

        if ($done) {
            $payment->load('user', 'invoice', 'organization');
            $payment->user?->notify(new PaymentReceiptNotification($payment));
            $admins = User::where('organization_id', $payment->organization_id)->where('role', 'org_admin')->where('is_active', true)->get();
            Notification::send($admins, new NewSaleNotification($payment));
        }

        return $done;
    }

    public function fail(Payment $payment, ?string $reason): void
    {
        Payment::whereKey($payment->id)->where('status', 'pending')
            ->update(['status' => 'failed', 'failure_reason' => mb_substr((string) $reason, 0, 500) ?: null, 'updated_at' => now()]);
    }

    private function fulfilCourse(Payment $payment): void
    {
        $user = User::findOrFail($payment->user_id);
        $course = Course::findOrFail($payment->course_id);

        $enrollment = $this->progress->enroll($user, $course);
        $enrollment->forceFill(['amount_paid' => $payment->total, 'payment_id' => $payment->id, 'subscription_id' => null])->save();
    }

    private function fulfilPlan(Payment $payment): void
    {
        $plan = SubscriptionPlan::findOrFail($payment->subscription_plan_id);

        $subscription = Subscription::where('user_id', $payment->user_id)->where('subscription_plan_id', $plan->id)
            ->active()->lockForUpdate()->latest('ends_at')->first();

        if ($subscription) {
            // Renewal: add a period to the end date.
            $subscription->forceFill(['ends_at' => $subscription->ends_at->copy()->addMonthsNoOverflow($plan->interval_months), 'reminder_sent_at' => null])->save();
        } else {
            $subscription = Subscription::create([
                'organization_id' => $payment->organization_id,
                'user_id' => $payment->user_id,
                'subscription_plan_id' => $plan->id,
                'plan_name' => $plan->name,
                'starts_at' => now(),
                'ends_at' => now()->addMonthsNoOverflow($plan->interval_months),
            ]);
            // Courses joined through an earlier, expired plan of the same kind open again.
            Enrollment::where('user_id', $payment->user_id)->whereIn('subscription_id',
                Subscription::where('user_id', $payment->user_id)->where('subscription_plan_id', $plan->id)->select('id'))
                ->update(['subscription_id' => $subscription->id]);
        }

        $payment->forceFill(['subscription_id' => $subscription->id])->save();
    }

    /** Join a course that the student's active plan includes. */
    public function enrollWithPlan(User $user, Course $course): Enrollment
    {
        $subscription = $user->activeSubscriptionFor($course);
        $existing = $this->progress->enrollmentFor($user, $course);

        $error = match (true) {
            ! $subscription => 'None of your plans include this course.',
            ! $course->isPublished() => 'This course is not open for enrollment.',
            $existing && $existing->grantsAccess() => 'You are already enrolled in this course.',
            $course->isFull() && ! $existing => 'This course is full.',
            default => null,
        };
        if ($error) {
            throw ValidationException::withMessages(['payment' => $error]);
        }

        $enrollment = $this->progress->enroll($user, $course);
        // Plan enrollments are not course sales; keep any earlier one-off purchase.
        if (! $enrollment->payment_id) {
            $enrollment->forceFill(['amount_paid' => 0, 'subscription_id' => $subscription->id])->save();
        }

        return $enrollment;
    }

    /* ---------------- Invoices ---------------- */

    public function createInvoice(Payment $payment): Invoice
    {
        if ($existing = Invoice::where('payment_id', $payment->id)->first()) {
            return $existing;
        }

        $org = Organization::whereKey($payment->organization_id)->lockForUpdate()->first();
        $c = $org->paymentConfig();
        $prefix = $c['invoice_prefix'] ?? 'INV-';
        $next = (int) Invoice::where('organization_id', $org->id)->count() + 1;
        $number = $prefix . now()->format('Y') . '-' . str_pad((string) $next, 5, '0', STR_PAD_LEFT);
        while (Invoice::where('organization_id', $org->id)->where('number', $number)->exists()) {
            $number = $prefix . now()->format('Y') . '-' . str_pad((string) ++$next, 5, '0', STR_PAD_LEFT);
        }

        $user = $payment->user;
        $rate = $payment->amount > 0 ? round(((float) $payment->tax / (float) $payment->amount) * 100, 2) : 0;

        return Invoice::create([
            'organization_id' => $org->id,
            'payment_id' => $payment->id,
            'user_id' => $payment->user_id,
            'number' => $number,
            'issued_at' => $payment->paid_at ?? now(),
            'subtotal' => $payment->amount,
            'tax_rate' => (float) ($c['tax_rate'] ?? $rate),
            'tax' => $payment->tax,
            'total' => $payment->total,
            'currency' => $payment->currency,
            'data' => [
                'seller' => [
                    'name' => $c['business_name'] ?? $org->name,
                    'address' => $c['business_address'] ?? null,
                    'tax_label' => $c['tax_label'] ?? 'GST',
                    'tax_id' => $c['tax_id'] ?? null,
                    'email' => $org->email ?? null,
                ],
                'buyer' => ['name' => $user?->name, 'email' => $user?->email],
                'lines' => [['description' => $payment->description, 'amount' => (float) $payment->amount]],
                'gateway' => $payment->gatewayName(),
                'gateway_payment_id' => $payment->gateway_payment_id,
                'footer' => $c['invoice_footer'] ?? null,
            ],
        ]);
    }

    /* ---------------- Refunds ---------------- */

    public function refund(Payment $payment): void
    {
        if ($payment->status !== 'paid' || ! $payment->gateway_payment_id) {
            throw ValidationException::withMessages(['refund' => 'Only completed payments can be refunded.']);
        }
        $gateway = GatewayFactory::for($payment->organization, $payment->gateway);
        if (! $gateway) {
            throw ValidationException::withMessages(['refund' => 'The ' . $payment->gatewayName() . ' keys are no longer set up, so the refund can\'t be sent.']);
        }

        try {
            $refundId = $gateway->refund($payment);
        } catch (GatewayException $e) {
            throw ValidationException::withMessages(['refund' => $e->getMessage()]);
        }

        DB::transaction(function () use ($payment, $refundId) {
            $payment->forceFill(['status' => 'refunded', 'refunded_at' => now(), 'refund_id' => $refundId])->save();

            if ($payment->purpose === 'course') {
                Enrollment::where('payment_id', $payment->id)->update(['status' => 'dropped', 'amount_paid' => 0]);
            } elseif ($payment->subscription) {
                $sub = $payment->subscription;
                $months = $payment->plan?->interval_months ?? 1;
                $end = $sub->ends_at->copy()->subMonthsNoOverflow($months);
                $sub->forceFill($end->lessThanOrEqualTo(now())
                    ? ['ends_at' => now(), 'cancelled_at' => now()]
                    : ['ends_at' => $end])->save();
            }
        });
    }
}
