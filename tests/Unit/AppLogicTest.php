<?php

namespace Tests\Unit;

use App\Payments\RazorpayGateway;
use App\Payments\StripeGateway;
use App\Services\BackupService;
use App\Services\GamificationService;
use App\Support\ActivityLog;
use App\Support\RichText;
use App\Support\StaffPermissions;
use Illuminate\Http\Request;
use Tests\TestCase;

/** Logic that needs the framework container (but no database). */
class AppLogicTest extends TestCase
{
    public function test_levels(): void
    {
        $settings = ['levels' => [[0, 'Beginner'], [100, 'Learner'], [300, 'Scholar']]];
        $g = app(GamificationService::class);

        $this->assertSame(['number' => 1, 'name' => 'Beginner', 'to_next' => 100, 'progress' => 0], array_intersect_key($g->level(0, $settings), array_flip(['number', 'name', 'to_next', 'progress'])));
        $this->assertSame(['number' => 2, 'name' => 'Learner', 'to_next' => 50, 'progress' => 75], array_intersect_key($g->level(250, $settings), array_flip(['number', 'name', 'to_next', 'progress'])));
        $top = $g->level(5000, $settings);
        $this->assertSame([3, 'Scholar', 0, 100, null], [$top['number'], $top['name'], $top['to_next'], $top['progress'], $top['next_name']]);
        // Order in settings doesn't matter
        $this->assertSame('Learner', $g->level(150, ['levels' => [[300, 'Scholar'], [0, 'Beginner'], [100, 'Learner']]])['name']);
    }

    public function test_staff_permission_defaults(): void
    {
        $defaults = StaffPermissions::defaults();
        $this->assertContains('grading', $defaults);
        $this->assertContains('courses.create', $defaults);
        $this->assertNotContains('courses.manage_all', $defaults);
        $this->assertNotContains('students.enroll', $defaults);
        $this->assertNotContains('courses.delete', $defaults);
        $this->assertFalse(StaffPermissions::allows(null, 'grading'));
        $this->assertFalse(StaffPermissions::allows(new \App\Models\User(['role' => 'org_admin']), 'not-a-permission'));
        $admin = new \App\Models\User();
        $admin->role = 'org_admin';
        $this->assertTrue(StaffPermissions::allows($admin, 'courses.manage_all'));
        $student = new \App\Models\User();
        $student->role = 'student';
        $this->assertFalse(StaffPermissions::allows($student, 'grading'));
    }

    public function test_activity_log_helpers(): void
    {
        $this->assertSame(['b', 'c'], ActivityLog::changedKeys(['a' => 1, 'b' => 2], ['a' => 1, 'b' => 3, 'c' => null === null ? 'x' : 0]));
        $this->assertSame([], ActivityLog::changedKeys(['a' => '1'], ['a' => 1])); // loose: "1" == 1
        $clean = (new \ReflectionMethod(ActivityLog::class, 'clean'))->invoke(null, ['api_key' => 'sk-123', 'name' => 'Ok', 'nested' => ['password' => 'p', 'x' => str_repeat('y', 300)]]);
        $this->assertSame('(hidden)', $clean['api_key']);
        $this->assertSame('(hidden)', $clean['nested']['password']);
        $this->assertSame(203, mb_strlen($clean['nested']['x'])); // cut to 200 + "..."
        foreach (ActivityLog::ACTIONS as [$group]) {
            $this->assertArrayHasKey($group, ActivityLog::GROUPS);
        }
    }

    public function test_rich_text_escapes_and_links(): void
    {
        $html = RichText::render("<script>alert(1)</script>\nSee https://example.com/a?b=1&c=2");
        $this->assertStringNotContainsString('<script>', $html);
        $this->assertStringContainsString('&lt;script&gt;', $html);
        $this->assertStringContainsString('<a href="https://example.com/a?b=1&amp;c=2"', $html);
        $this->assertStringContainsString('rel="noopener noreferrer nofollow"', $html);
        $this->assertStringContainsString('<br', $html);
        $this->assertStringNotContainsString('href="javascript', RichText::render('javascript:alert(1)'));
    }

    public function test_razorpay_signatures(): void
    {
        $gw = new RazorpayGateway('rzp_test_x', 'secret', 'hook');
        $payment = new \App\Models\Payment();
        $payment->gateway_order_id = 'order_1';
        $sig = hash_hmac('sha256', 'order_1|pay_1', 'secret');

        $this->assertSame('pay_1', $gw->confirmReturn($payment, Request::create('/', 'POST', ['razorpay_order_id' => 'order_1', 'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => $sig])));
        $this->assertNull($gw->confirmReturn($payment, Request::create('/', 'POST', ['razorpay_order_id' => 'order_1', 'razorpay_payment_id' => 'pay_2', 'razorpay_signature' => $sig])));
        $this->assertNull($gw->confirmReturn($payment, Request::create('/', 'POST', ['razorpay_order_id' => 'order_X', 'razorpay_payment_id' => 'pay_1', 'razorpay_signature' => hash_hmac('sha256', 'order_X|pay_1', 'secret')])));
        $this->assertTrue($gw->isTestMode());

        $body = json_encode(['event' => 'payment.failed', 'payload' => ['payment' => ['entity' => ['id' => 'pay_9', 'order_id' => 'order_9', 'error_description' => 'Card declined']]]]);
        $req = Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_X_RAZORPAY_SIGNATURE' => hash_hmac('sha256', $body, 'hook')], $body);
        $this->assertSame(['order_id' => 'order_9', 'payment_id' => 'pay_9', 'status' => 'failed', 'reason' => 'Card declined'], $gw->parseWebhook($req));
        $this->assertNull((new RazorpayGateway('k', 's'))->parseWebhook($req)); // no webhook secret set
    }

    public function test_stripe_webhook_signature(): void
    {
        $gw = new StripeGateway('sk_live_x', 'whsec_1');
        $this->assertFalse($gw->isTestMode());
        $body = json_encode(['type' => 'checkout.session.completed', 'data' => ['object' => ['id' => 'cs_1', 'payment_status' => 'paid', 'payment_intent' => 'pi_1']]]);
        $make = fn (int $t, string $secret) => Request::create('/', 'POST', [], [], [], ['CONTENT_TYPE' => 'application/json', 'HTTP_STRIPE_SIGNATURE' => "t={$t},v1=" . hash_hmac('sha256', "{$t}.{$body}", $secret)], $body);

        $this->assertSame('paid', $gw->parseWebhook($make(time(), 'whsec_1'))['status']);
        $this->assertNull($gw->parseWebhook($make(time(), 'wrong')));
        $this->assertNull($gw->parseWebhook($make(time() - 1000, 'whsec_1'))); // replayed
    }

    public function test_backup_names_and_sizes(): void
    {
        $this->assertSame('512 B', BackupService::humanSize(512));
        $this->assertSame('1.5 KB', BackupService::humanSize(1536));
        $this->assertSame('2.0 GB', BackupService::humanSize(2 * 1024 ** 3));
        $this->assertMatchesRegularExpression(BackupService::NAME_PATTERN, 'backup-2026-12-30-153000.zip');
        foreach (['../.env', 'backup-2026-12-30-153000.zip/../x', 'backup-1.zip', 'Backup-2026-12-30-153000.zip'] as $bad) {
            $this->assertDoesNotMatchRegularExpression(BackupService::NAME_PATTERN, $bad);
        }
    }
}
