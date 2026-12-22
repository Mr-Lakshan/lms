<?php

namespace Tests\Feature\Lms;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Subscription;
use App\Models\SubscriptionPlan;
use App\Services\PaymentService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class PaymentsPhase13Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected Course $paid;

    private const RZP_SECRET = 'rzp_secret_123';
    private const RZP_HOOK = 'hook_secret_456';
    private const STRIPE_HOOK = 'whsec_test_789';

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->setUpOrganization();
        $this->paid = $this->makeCourse(['title' => 'Advanced Physics', 'price' => 1180]);
        $this->makeLesson($this->paid, ['title' => 'Intro', 'is_published' => true]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function useRazorpay(array $extra = []): void
    {
        $this->org->forceFill(['currency' => 'INR', 'payment_gateway' => 'razorpay', 'payment_settings' => $extra + [
            'razorpay_key_id' => 'rzp_test_ABC123', 'razorpay_key_secret' => self::RZP_SECRET, 'razorpay_webhook_secret' => self::RZP_HOOK,
            'tax_rate' => 18, 'tax_label' => 'GST', 'prices_include_tax' => true, 'tax_id' => '27ABCDE1234F1Z5', 'invoice_prefix' => 'DS-',
        ]])->save();
        $this->student->unsetRelation('organization');
        Http::fake(['api.razorpay.com/v1/orders' => Http::response(['id' => 'order_TEST1', 'status' => 'created'])]);
    }

    private function useStripe(): void
    {
        $this->org->forceFill(['currency' => 'USD', 'payment_gateway' => 'stripe', 'payment_settings' => [
            'stripe_publishable_key' => 'pk_test_x', 'stripe_secret_key' => 'sk_test_abc', 'stripe_webhook_secret' => self::STRIPE_HOOK, 'tax_rate' => 0,
        ]])->save();
        $this->student->unsetRelation('organization');
    }

    private function rzpSignature(string $order, string $payment): string
    {
        return hash_hmac('sha256', $order . '|' . $payment, self::RZP_SECRET);
    }

    /* ---------- Paid courses: Razorpay ---------- */

    public function test_buy_course_with_razorpay(): void
    {
        $this->useRazorpay();
        $this->actingAs($this->student)->get(route('student.courses.show', $this->paid))->assertOk()->assertSee('Buy for ₹1,180');

        $this->actingAs($this->student)->post(route('student.courses.buy', $this->paid))->assertRedirect();
        $payment = Payment::firstOrFail();
        $this->assertSame(['1000.00', '180.00', '1180.00', 'INR'], [$payment->amount, $payment->tax, $payment->total, $payment->currency]);

        $this->actingAs($this->student)->get(route('payments.checkout', $payment))->assertOk()
            ->assertSee('checkout.razorpay.com/v1/checkout.js', false)->assertSee('order_TEST1')->assertSee('rzp_test_ABC123');
        Http::assertSent(fn ($r) => $r->url() === 'https://api.razorpay.com/v1/orders' && $r['amount'] === 118000 && $r['currency'] === 'INR');

        // A forged signature is refused.
        $this->actingAs($this->student)->post(route('payments.razorpay', $payment), [
            'razorpay_order_id' => 'order_TEST1', 'razorpay_payment_id' => 'pay_FAKE', 'razorpay_signature' => 'nope',
        ])->assertRedirect(route('payments.done', $payment));
        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertFalse(Enrollment::where('user_id', $this->student->id)->exists());

        // Real one: a fresh attempt.
        $this->actingAs($this->student)->post(route('student.courses.buy', $this->paid));
        $payment = Payment::latest('id')->first();
        $this->actingAs($this->student)->get(route('payments.checkout', $payment));
        $this->actingAs($this->student)->post(route('payments.razorpay', $payment), [
            'razorpay_order_id' => 'order_TEST1', 'razorpay_payment_id' => 'pay_OK1', 'razorpay_signature' => $this->rzpSignature('order_TEST1', 'pay_OK1'),
        ])->assertRedirect(route('payments.done', $payment));

        $payment->refresh();
        $this->assertSame('paid', $payment->status);
        $enrollment = Enrollment::where('user_id', $this->student->id)->firstOrFail();
        $this->assertTrue($enrollment->grantsAccess());
        $this->assertSame('1180.00', $enrollment->amount_paid);
        $this->assertSame($payment->id, $enrollment->payment_id);

        $invoice = Invoice::firstOrFail();
        $this->assertSame('DS-' . now()->format('Y') . '-00001', $invoice->number);
        $this->assertSame('27ABCDE1234F1Z5', $invoice->data['seller']['tax_id']);

        $this->assertSame(['payment'], $this->student->fresh()->notifications()->get()->pluck('data.type')->all());
        $this->assertSame(['sale'], $this->admin->fresh()->notifications()->get()->pluck('data.type')->all());
        $this->actingAs($this->student)->get(route('payments.done', $payment))->assertOk()->assertSee('Payment successful')->assertSee('Download invoice');

        // Invoice PDF: owner yes, others no.
        $this->actingAs($this->student)->get(route('student.invoices.download', $invoice))->assertOk()->assertHeader('content-type', 'application/pdf');
        $this->actingAs($this->makeUser('student', $this->org))->get(route('student.invoices.download', $invoice))->assertNotFound();
        $this->actingAs($this->admin)->get(route('admin.payments.invoice', $invoice))->assertOk();
    }

    public function test_razorpay_webhook_confirms_once_and_checks_signature(): void
    {
        $this->useRazorpay();
        $this->actingAs($this->student)->post(route('student.courses.buy', $this->paid));
        $payment = Payment::firstOrFail();
        $this->actingAs($this->student)->get(route('payments.checkout', $payment));
        auth()->logout();

        $body = json_encode(['event' => 'payment.captured', 'payload' => ['payment' => ['entity' => ['id' => 'pay_HOOK', 'order_id' => 'order_TEST1', 'status' => 'captured']]]]);
        $url = route('payments.webhook', ['gateway' => 'razorpay', 'organization' => $this->org->id]);

        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => 'bad'], $body)->assertStatus(400);
        $this->assertSame('pending', $payment->fresh()->status);

        $sig = hash_hmac('sha256', $body, self::RZP_HOOK);
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $sig], $body)->assertOk();
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => $sig], $body)->assertOk(); // retried

        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('pay_HOOK', $payment->fresh()->gateway_payment_id);
        $this->assertSame(1, Invoice::count());
        $this->assertSame(1, $this->student->fresh()->notifications()->count());

        // The browser coming back afterwards changes nothing.
        $this->actingAs($this->student)->post(route('payments.razorpay', $payment), [
            'razorpay_order_id' => 'order_TEST1', 'razorpay_payment_id' => 'pay_HOOK', 'razorpay_signature' => $this->rzpSignature('order_TEST1', 'pay_HOOK'),
        ]);
        $this->assertSame(1, Invoice::count());
    }

    /* ---------- Paid courses: Stripe ---------- */

    public function test_buy_course_with_stripe_and_webhook(): void
    {
        $this->useStripe();
        Http::fake([
            'api.stripe.com/v1/checkout/sessions/cs_test_1' => Http::response(['id' => 'cs_test_1', 'payment_status' => 'paid', 'payment_intent' => 'pi_123']),
            'api.stripe.com/v1/checkout/sessions' => Http::response(['id' => 'cs_test_1', 'url' => 'https://checkout.stripe.com/c/pay/cs_test_1']),
        ]);

        $this->actingAs($this->student)->post(route('student.courses.buy', $this->paid));
        $payment = Payment::firstOrFail();
        $this->assertSame(['1180.00', '0.00', 'USD'], [$payment->total, $payment->tax, $payment->currency]);

        $this->actingAs($this->student)->get(route('payments.checkout', $payment))->assertRedirect('https://checkout.stripe.com/c/pay/cs_test_1');
        Http::assertSent(fn ($r) => str_ends_with($r->url(), '/checkout/sessions') && $r['line_items'][0]['price_data']['unit_amount'] === 118000
            && $r['line_items'][0]['price_data']['currency'] === 'usd' && $r['client_reference_id'] === (string) $payment->id);

        // Wrong session id on return: nothing happens.
        $this->actingAs($this->student)->get(route('payments.return', ['payment' => $payment, 'session_id' => 'cs_other']))->assertRedirect(route('payments.done', $payment));
        $this->assertSame('pending', $payment->fresh()->status);

        $this->actingAs($this->student)->get(route('payments.return', ['payment' => $payment, 'session_id' => 'cs_test_1']));
        $this->assertSame('paid', $payment->fresh()->status);
        $this->assertSame('pi_123', $payment->fresh()->gateway_payment_id);

        // Webhook for another, expired checkout marks it failed.
        $this->actingAs($this->student)->post(route('student.courses.buy', $this->makeCourse(['title' => 'Chem', 'price' => 50])));
        $second = Payment::latest('id')->first();
        $second->update(['gateway_order_id' => 'cs_test_2']);
        auth()->logout();
        $body = json_encode(['type' => 'checkout.session.expired', 'data' => ['object' => ['id' => 'cs_test_2', 'payment_status' => 'unpaid']]]);
        $t = time();
        $header = 't=' . $t . ',v1=' . hash_hmac('sha256', $t . '.' . $body, self::STRIPE_HOOK);
        $url = route('payments.webhook', ['gateway' => 'stripe', 'organization' => $this->org->id]);
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => $header], $body)->assertOk();
        $this->assertSame('failed', $second->fresh()->status);

        // Old (replayed) or forged signatures are refused.
        $old = time() - 3600;
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't=' . $old . ',v1=' . hash_hmac('sha256', $old . '.' . $body, self::STRIPE_HOOK)], $body)->assertStatus(400);
        $this->call('POST', $url, [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => 't=' . $t . ',v1=abc'], $body)->assertStatus(400);
    }

    /* ---------- Plans ---------- */

    public function test_plan_purchase_access_expiry_and_renewal(): void
    {
        $this->useRazorpay(['tax_rate' => 0]);
        $plan = SubscriptionPlan::create(['organization_id' => $this->org->id, 'name' => 'All Access', 'price' => 499, 'interval_months' => 1, 'access' => 'all', 'is_active' => true]);

        $this->actingAs($this->student)->get(route('student.plans'))->assertOk()->assertSee('All Access')->assertSee('₹499');
        $this->actingAs($this->student)->get(route('student.courses.show', $this->paid))->assertOk()->assertSee('Or get it with a plan');

        Carbon::setTestNow(Carbon::parse('2026-12-01 10:00'));
        $this->actingAs($this->student)->post(route('student.plans.buy', $plan));
        $payment = Payment::firstOrFail();
        app(PaymentService::class)->begin($payment);
        app(PaymentService::class)->complete($payment->fresh(), 'pay_PLAN1');

        $sub = Subscription::firstOrFail();
        $this->assertSame('2027-01-01', $sub->ends_at->toDateString());

        // Join the paid course through the plan.
        $this->actingAs($this->student)->get(route('student.courses.show', $this->paid))->assertOk()->assertSee('Enroll with your plan');
        $this->actingAs($this->student)->post(route('student.courses.enroll-plan', $this->paid))->assertRedirect();
        $enrollment = Enrollment::where('user_id', $this->student->id)->firstOrFail();
        $this->assertSame($sub->id, $enrollment->subscription_id);
        $this->assertSame('0.00', $enrollment->amount_paid);
        $this->assertTrue($enrollment->fresh()->grantsAccess());

        // Reminder 3 days before the end, once.
        Carbon::setTestNow(Carbon::parse('2026-12-29 10:00'));
        $this->artisan('lms:subscription-reminders')->expectsOutputToContain('Sent 1')->assertSuccessful();
        $this->artisan('lms:subscription-reminders')->expectsOutputToContain('Sent 0')->assertSuccessful();

        // After the end: locked, renewal message shown.
        Carbon::setTestNow(Carbon::parse('2027-01-02 10:00'));
        $this->assertFalse($enrollment->fresh()->grantsAccess());
        $this->actingAs($this->student)->get(route('student.courses.show', $this->paid))->assertOk()->assertSee('Your plan has ended');

        // Renewing (new period) opens it again.
        $this->actingAs($this->student)->post(route('student.plans.buy', $plan));
        $renew = Payment::latest('id')->first();
        app(PaymentService::class)->begin($renew);
        app(PaymentService::class)->complete($renew->fresh(), 'pay_PLAN2');
        $this->assertTrue($enrollment->fresh()->grantsAccess());

        // Renewing while active adds a period on top.
        $this->actingAs($this->student)->post(route('student.plans.buy', $plan));
        $again = Payment::latest('id')->first();
        $this->assertStringStartsWith('Renewal:', $again->description);
        app(PaymentService::class)->begin($again);
        app(PaymentService::class)->complete($again->fresh(), 'pay_PLAN3');
        $this->assertSame('2027-03-02', Subscription::latest('id')->first()->ends_at->toDateString());
    }

    public function test_selected_course_plans_only_cover_those_courses(): void
    {
        $this->useRazorpay();
        $other = $this->makeCourse(['title' => 'Biology', 'price' => 300]);
        $plan = SubscriptionPlan::create(['organization_id' => $this->org->id, 'name' => 'Physics Pack', 'price' => 299, 'interval_months' => 3, 'access' => 'selected', 'is_active' => true]);
        $plan->courses()->sync([$this->paid->id]);
        Subscription::create(['organization_id' => $this->org->id, 'user_id' => $this->student->id, 'subscription_plan_id' => $plan->id, 'plan_name' => $plan->name, 'starts_at' => now(), 'ends_at' => now()->addMonths(3)]);

        $this->actingAs($this->student)->post(route('student.courses.enroll-plan', $other))->assertSessionHasErrors('payment');
        $this->actingAs($this->student)->post(route('student.courses.enroll-plan', $this->paid))->assertSessionHasNoErrors();
    }

    /* ---------- Rules ---------- */

    public function test_rules_and_guards(): void
    {
        // No gateway set up: no buying.
        $this->actingAs($this->student)->get(route('student.courses.show', $this->paid))->assertOk()->assertSee("Online payment isn't set up yet", false);
        $this->actingAs($this->student)->post(route('student.courses.buy', $this->paid))->assertSessionHasErrors('payment');

        $this->useRazorpay();
        $free = $this->makeCourse(['title' => 'Free one', 'price' => 0]);
        $this->actingAs($this->student)->post(route('student.courses.buy', $free))->assertSessionHasErrors('payment');
        $this->actingAs($this->student)->post(route('student.courses.enroll', $this->paid))->assertSessionHas('error');

        // Someone else's payment can't be used.
        $this->actingAs($this->student)->post(route('student.courses.buy', $this->paid));
        $payment = Payment::firstOrFail();
        $other = $this->makeUser('student', $this->org);
        $this->actingAs($other)->get(route('payments.checkout', $payment))->assertNotFound();
        $this->actingAs($other)->post(route('payments.razorpay', $payment), [])->assertNotFound();

        // Gateway error: shown kindly, payment marked failed.
        Http::swap(new \Illuminate\Http\Client\Factory());
        Http::fake(['api.razorpay.com/*' => Http::response(['error' => ['description' => 'Authentication failed']], 401)]);
        $this->actingAs($this->student)->get(route('payments.checkout', $payment))->assertSessionHasErrors('payment');
        $this->assertSame('failed', $payment->fresh()->status);
        $this->assertStringContainsString('Authentication failed', $payment->fresh()->failure_reason);

        // Webhooks for unknown organizations/gateways
        $this->post('/webhooks/payments/paypal/' . $this->org->id)->assertNotFound();
        $this->postJson(route('payments.webhook', ['gateway' => 'stripe', 'organization' => $this->org->id]), [])->assertStatus(400);
    }

    /* ---------- Admin ---------- */

    public function test_admin_settings_keep_secrets_and_test_connection(): void
    {
        $this->actingAs($this->admin)->put(route('admin.payments.settings.update'), [
            'currency' => 'INR', 'payment_gateway' => 'razorpay', 'razorpay_key_id' => 'rzp_live_XYZ', 'razorpay_key_secret' => 'live_secret',
            'tax_rate' => 18, 'tax_label' => 'GST', 'prices_include_tax' => 1, 'business_name' => 'Demo School Pvt Ltd', 'invoice_prefix' => 'DS/',
        ])->assertSessionHasNoErrors();

        $org = $this->org->fresh();
        $this->assertSame('live_secret', $org->paymentConfig()['razorpay_key_secret']);
        $this->assertStringNotContainsString('live_secret', (string) $org->getRawOriginal('payment_settings')); // encrypted at rest

        // Saving again without the secret keeps it; the page never shows it.
        $this->actingAs($this->admin)->put(route('admin.payments.settings.update'), ['currency' => 'INR', 'payment_gateway' => 'razorpay', 'razorpay_key_id' => 'rzp_live_XYZ', 'tax_rate' => 18]);
        $this->assertSame('live_secret', $this->org->fresh()->paymentConfig()['razorpay_key_secret']);
        $this->actingAs($this->admin)->get(route('admin.payments.settings'))->assertOk()->assertDontSee('live_secret')->assertSee('(saved, leave empty to keep)')
            ->assertSee(route('payments.webhook', ['gateway' => 'razorpay', 'organization' => $this->org->id]));

        $this->actingAs($this->admin)->put(route('admin.payments.settings.update'), ['currency' => 'XYZ', 'razorpay_key_id' => 'abc', 'stripe_secret_key' => 'pk_wrong'])
            ->assertSessionHasErrors(['currency', 'razorpay_key_id', 'stripe_secret_key']);

        Http::fake(['api.razorpay.com/*' => Http::sequence()
            ->push(['items' => []], 200)
            ->push(['error' => ['description' => 'The api key provided is invalid']], 401)]);
        $this->actingAs($this->admin)->post(route('admin.payments.settings.test'))->assertSessionHas('success', 'Connected to Razorpay (live mode).');
        $this->actingAs($this->admin)->post(route('admin.payments.settings.test'))->assertSessionHas('error', 'Razorpay rejected the keys: The api key provided is invalid');

        // Teachers can't see payments.
        $this->actingAs($this->teacher)->get(route('admin.payments.index'))->assertRedirect();
    }

    public function test_admin_plans_revenue_export_and_refund(): void
    {
        $this->useRazorpay();
        $this->actingAs($this->admin)->post(route('admin.payments.plans.store'), ['name' => 'Physics Pack', 'price' => 999, 'interval_months' => 12, 'access' => 'selected', 'is_active' => 1])
            ->assertSessionHasErrors('course_ids');
        $this->actingAs($this->admin)->post(route('admin.payments.plans.store'), [
            'name' => 'Physics Pack', 'price' => 999, 'interval_months' => 12, 'access' => 'selected', 'course_ids' => [$this->paid->id], 'is_active' => 1,
        ])->assertRedirect(route('admin.payments.plans'));
        $plan = SubscriptionPlan::firstOrFail();
        $this->assertSame([$this->paid->id], $plan->courses()->pluck('courses.id')->all());

        // A sale
        $this->actingAs($this->student)->post(route('student.courses.buy', $this->paid));
        $payment = Payment::firstOrFail();
        app(PaymentService::class)->begin($payment);
        app(PaymentService::class)->complete($payment->fresh(), 'pay_SALE');

        $page = $this->actingAs($this->admin)->get(route('admin.payments.index'))->assertOk();
        $page->assertSee('₹1,180')->assertSee('Advanced Physics')->assertSee('DS-');
        $this->assertSame(1180.0, $page->viewData('stats')['all_time']);
        $csv = $this->actingAs($this->admin)->get(route('admin.payments.export'))->assertOk()->streamedContent();
        $this->assertStringContainsString('pay_SALE', $csv);

        // Refund through the gateway: student loses access, revenue drops.
        Http::fake(['api.razorpay.com/v1/payments/pay_SALE/refund' => Http::response(['id' => 'rfnd_1'])]);
        $this->actingAs($this->admin)->post(route('admin.payments.refund', $payment))->assertSessionHas('success');
        $this->assertSame('refunded', $payment->fresh()->status);
        $this->assertSame('rfnd_1', $payment->fresh()->refund_id);
        $this->assertFalse(Enrollment::where('user_id', $this->student->id)->first()->grantsAccess());
        $this->assertSame(0.0, $this->actingAs($this->admin)->get(route('admin.payments.index'))->viewData('stats')['all_time']);
        $this->actingAs($this->admin)->post(route('admin.payments.refund', $payment))->assertSessionHasErrors('refund');

        // Plans with active subscribers can't be deleted.
        Subscription::create(['organization_id' => $this->org->id, 'user_id' => $this->student->id, 'subscription_plan_id' => $plan->id, 'plan_name' => $plan->name, 'starts_at' => now(), 'ends_at' => now()->addYear()]);
        $this->actingAs($this->admin)->delete(route('admin.payments.plans.destroy', $plan))->assertSessionHas('error');
        $this->assertSame(1, SubscriptionPlan::count());
    }

    public function test_pages_render(): void
    {
        $this->useRazorpay();
        $this->actingAs($this->admin)->get(route('admin.payments.index'))->assertOk()->assertSee('Revenue by month');
        $this->actingAs($this->admin)->get(route('admin.payments.plans'))->assertOk()->assertSee('New plan');
        $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee(route('admin.payments.index'));
        $this->actingAs($this->student)->get(route('student.billing'))->assertOk()->assertSee('No payments yet');
        $this->actingAs($this->student)->get(route('student.dashboard'))->assertOk()->assertSee(route('student.plans'));
        $this->actingAs($this->student)->get(route('notifications.preferences'))->assertOk()->assertSee('Payment receipts');
        // Prices across the app use the organization's currency.
        $this->actingAs($this->teacher)->get(route('admin.courses.index'))->assertOk()->assertSee('₹');
    }
}
