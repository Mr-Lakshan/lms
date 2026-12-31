<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\ProtectUpdater;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Lms\CreatesLmsData;
use Tests\TestCase;

/**
 * Phase 15 security suite: things an attacker would try besides opening other people's pages.
 */
class HardeningTest extends TestCase
{
    use RefreshDatabase, CreatesLmsData, WalksRoutes;

    private const XSS = '<script>alert("xss")</script>"><img src=x onerror=a()>'; // short enough for every name column

    /** Every page, for every role, with hostile text in every name, title and message. */
    public function test_hostile_text_is_never_run_on_any_page(): void
    {
        [$params, $users] = $this->seedSchool('Hostile School', taint: self::XSS);
        $pages = 0;

        foreach ($this->routes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! ($roles = $this->roles($route)) || ! $url = $this->url($route, $params)) {
                continue;
            }
            foreach ($roles as $role) {
                $res = $this->actingAs($users[$role])->get($url);
                if (! $res->isOk() || ! str_contains((string) $res->headers->get('Content-Type'), 'html')) {
                    continue;
                }
                $html = $res->getContent();
                $this->assertStringNotContainsString('<script>alert("xss")', $html, "Raw script on {$route->getName()} for {$role}");
                $this->assertStringNotContainsString('<img src=x onerror', $html, "Raw image trick on {$route->getName()} for {$role}");
                $pages++;
            }
        }
        $this->assertGreaterThan(100, $pages);
    }

    /** Odd input in search boxes, sorting and filters must never break a page (500) or reach the database raw. */
    public function test_injection_style_input_never_breaks_a_page(): void
    {
        [$params, $users] = $this->seedSchool();
        $evil = ["' OR 1=1 --", '1; DROP TABLE users', '"><svg onload=alert(1)>', '../../.env', '%00', str_repeat('A', 3000), '[]'];
        $keys = ['q', 'search', 'sort', 'direction', 'dir', 'status', 'role', 'filter', 'range', 'from', 'to', 'course', 'quiz', 'page', 'per_page', 'type', 'group', 'tab'];
        $pages = 0;
        $broken = [];

        foreach ($this->routes() as $route) {
            if (! in_array('GET', $route->methods(), true) || ! ($roles = $this->roles($route)) || ! $url = $this->url($route, $params)) {
                continue;
            }
            foreach ($evil as $i => $value) {
                $role = $roles[$i % count($roles)];
                $query = array_fill_keys($keys, $value);
                $res = $this->actingAs($users[$role])->get($url . '?' . http_build_query($query));
                if ($res->getStatusCode() >= 500) {
                    $broken[] = "{$route->getName()} ({$role}) with " . substr($value, 0, 30);
                }
                $pages++;
            }
            // Array values where a text is expected
            $res = $this->actingAs($users[$roles[0]])->get($url . '?' . http_build_query(array_fill_keys($keys, ['a' => ['b']])));
            if ($res->getStatusCode() >= 500) {
                $broken[] = "{$route->getName()} with array input";
            }
        }
        $this->assertSame([], $broken);
        $this->assertGreaterThan(500, $pages);
        $this->assertTrue(\Illuminate\Support\Facades\Schema::hasTable('users'));
    }

    public function test_people_cannot_give_themselves_a_role_or_school(): void
    {
        $this->setUpOrganization();
        $other = \App\Models\Organization::create(['name' => 'Other', 'status' => 'active']);

        // Sign-up
        $this->post('/register', ['name' => 'Mallory', 'email' => 'mallory@example.com', 'password' => 'Secret-Pass-123', 'password_confirmation' => 'Secret-Pass-123',
            'role' => 'super_admin', 'organization_id' => $other->id, 'is_active' => 1]);
        $mallory = User::where('email', 'mallory@example.com')->first();
        $this->assertNotNull($mallory);
        $this->assertNotSame('super_admin', $mallory->role);
        $this->assertNull($mallory->organization_id);
        auth()->logout();

        // Profile
        $this->actingAs($this->student)->patch('/profile', ['name' => 'Still Student', 'email' => $this->student->email, 'role' => 'org_admin', 'organization_id' => $other->id, 'staff_role_id' => 1]);
        $this->student->refresh();
        $this->assertSame(['Still Student', 'student', $this->org->id, null], [$this->student->name, $this->student->role, $this->student->organization_id, $this->student->staff_role_id]);

        // An org admin can't create a super admin or a user in another school
        $this->actingAs($this->admin)->post(route('admin.users.store'), ['name' => 'Boss', 'email' => 'boss@example.com', 'password' => 'Secret-Pass-123', 'password_confirmation' => 'Secret-Pass-123', 'role' => 'super_admin']);
        $this->assertNull(User::where('email', 'boss@example.com')->first());
        $this->actingAs($this->admin)->post(route('admin.users.store'), ['name' => 'Moved', 'email' => 'moved@example.com', 'password' => 'Secret-Pass-123', 'password_confirmation' => 'Secret-Pass-123', 'role' => 'teacher', 'organization_id' => $other->id]);
        $this->assertSame($this->org->id, User::where('email', 'moved@example.com')->value('organization_id'));
    }

    public function test_password_guessing_is_slowed_down(): void
    {
        $user = User::factory()->create(['email' => 'target@example.com', 'password' => Hash::make('Right-Pass-123'), 'role' => 'student']);
        for ($i = 0; $i < 5; $i++) {
            $this->post('/login', ['email' => 'target@example.com', 'password' => 'wrong-' . $i])->assertSessionHasErrors('email');
        }
        $res = $this->post('/login', ['email' => 'target@example.com', 'password' => 'Right-Pass-123']);
        $res->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many', session('errors')->first('email'));
        $this->assertGuest();

        // Passwords are stored hashed and never sent to the browser.
        $this->assertNotSame('Right-Pass-123', $user->getRawOriginal('password'));
        $this->assertArrayNotHasKey('password', $user->toArray());
        $this->assertArrayNotHasKey('two_factor_secret', $user->toArray());
    }

    public function test_browser_protection_headers_and_cookies(): void
    {
        $res = $this->get('/login');
        $res->assertHeader('X-Content-Type-Options', 'nosniff');
        $res->assertHeader('X-Frame-Options', 'SAMEORIGIN');
        $res->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $this->assertTrue(config('session.http_only'));
        $this->assertContains(config('session.same_site'), ['lax', 'strict']);

        // Forms need the CSRF token outside tests.
        $this->assertContains(\Illuminate\Foundation\Http\Middleware\ValidateCsrfToken::class, app(\Illuminate\Contracts\Http\Kernel::class)->getMiddlewareGroups()['web']);
        $this->assertStringContainsString('name="_token"', $res->getContent());
    }

    public function test_private_files_need_a_signed_link(): void
    {
        Storage::disk('local')->put('assignments/secret.txt', 'private answer');
        $this->get('/storage/assignments/secret.txt')->assertForbidden();
        $this->assertStringNotContainsString('APP_KEY', $this->get('/storage/../.env')->getContent());
        $this->assertStringNotContainsString('APP_KEY', $this->get('/storage/%2e%2e/%2e%2e/.env')->getContent());
        $this->get(Storage::disk('local')->temporaryUrl('assignments/secret.txt', now()->addMinute()))->assertOk();
        Storage::disk('local')->delete('assignments/secret.txt');
    }

    public function test_web_updater_is_only_for_super_admins(): void
    {
        $this->setUpOrganization();
        foreach (['/update', '/update/overview', '/update/database', '/update/final'] as $url) {
            $this->get($url)->assertNotFound();
            $this->actingAs($this->admin)->get($url)->assertNotFound();
            auth()->logout();
        }

        $super = $this->makeUser('super_admin');
        $request = Request::create('/update/database');
        $request->setUserResolver(fn () => $super);
        $this->assertSame('passed', (new ProtectUpdater)->handle($request, fn () => response('passed'))->getContent());
    }

    public function test_demo_accounts_are_never_added_to_a_live_site(): void
    {
        $this->makeUser('student', null, ['email' => 'real@school.in']);
        $this->artisan('db:seed', ['--force' => true])->assertSuccessful();
        $this->assertSame(0, User::whereIn('email', ['superadmin@lms.com', 'admin@demoschool.com'])->count());
        $this->assertSame(1, User::count());
    }

    public function test_spreadsheet_exports_dont_run_formulas(): void
    {
        $this->setUpOrganization();
        $this->student->update(['name' => '=HYPERLINK("http://evil.example","Click")']);
        $course = $this->makeCourse();
        \App\Models\Payment::create(['organization_id' => $this->org->id, 'user_id' => $this->student->id, 'purpose' => 'course', 'course_id' => $course->id, 'description' => '+Course', 'amount' => 10, 'tax' => 0, 'total' => 10, 'currency' => 'INR', 'gateway' => 'offline', 'status' => 'paid', 'paid_at' => now()]);
        \App\Support\ActivityLog::record('user.updated', $this->student, '@SUM(1+1)', user: $this->student);
        $live = \App\Models\LiveClass::create(['organization_id' => $this->org->id, 'course_id' => $course->id, 'created_by' => $this->teacher->id, 'title' => '-Live', 'platform' => 'other', 'join_url' => 'https://example.com', 'starts_at' => now(), 'duration_minutes' => 30]);
        \App\Models\Enrollment::create(['user_id' => $this->student->id, 'course_id' => $course->id]);

        foreach ([route('admin.payments.export'), route('admin.activity.export'), route('admin.live-classes.attendance.export', $live)] as $url) {
            $csv = $this->actingAs($this->admin)->get($url)->assertOk()->streamedContent();
            foreach (str_getcsv(str_replace("\r", '', $csv), "\n") as $line) {
                foreach (array_filter(str_getcsv($line), 'is_string') as $cell) {
                    $this->assertDoesNotMatchRegularExpression('/^[=+\-@]/', $cell, "Formula cell in {$url}: {$cell}");
                }
            }
        }
    }

    public function test_turned_off_accounts_and_schools_cannot_use_the_lms(): void
    {
        $this->setUpOrganization();
        $this->student->update(['password' => Hash::make('Right-Pass-123')]);

        // A turned-off account can't sign in.
        $this->student->update(['is_active' => false]);
        $this->post('/login', ['email' => $this->student->email, 'password' => 'Right-Pass-123'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('turned off', session('errors')->first('email'));
        $this->assertGuest();

        // Someone already signed in is signed out on their next click.
        $this->student->update(['is_active' => true]);
        $this->post('/login', ['email' => $this->student->email, 'password' => 'Right-Pass-123']);
        $this->assertAuthenticated();
        $this->get(route('student.dashboard'))->assertOk();
        $this->student->update(['is_active' => false]);
        $this->app['auth']->forgetGuards(); // a new request loads the user fresh from the database
        $this->get(route('student.dashboard'))->assertRedirect(route('login'));
        $this->assertGuest();

        // A suspended school: its people can't sign in; the super admin still can.
        $this->student->update(['is_active' => true]);
        $this->org->update(['status' => 'suspended']);
        $this->post('/login', ['email' => $this->student->email, 'password' => 'Right-Pass-123'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('not active', session('errors')->first('email'));
        $this->assertGuest();

        $super = $this->makeUser('super_admin', null, ['password' => Hash::make('Right-Pass-123')]);
        $this->post('/login', ['email' => $super->email, 'password' => 'Right-Pass-123']);
        $this->assertAuthenticatedAs($super);
    }
}
