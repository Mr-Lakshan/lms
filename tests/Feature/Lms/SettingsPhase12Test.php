<?php

namespace Tests\Feature\Lms;

use App\Models\Announcement;
use App\Models\Organization;
use App\Models\Setting;
use App\Models\User;
use App\Services\PlatformSettings;
use App\Support\Regional;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SettingsPhase12Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    protected User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpOrganization();
        $this->super = $this->makeUser('super_admin');
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function saveSystem(string $section, array $data)
    {
        return $this->actingAs($this->super)->put(route('superadmin.settings.update', $section), $data);
    }

    private function saveOrg(array $data)
    {
        return $this->actingAs($this->admin)->put(route('admin.settings.update'), $data + ['name' => $this->org->name]);
    }

    /* ---------- 12.1 System settings ---------- */

    public function test_only_super_admin_opens_system_settings(): void
    {
        $this->actingAs($this->super)->get(route('superadmin.settings.index'))->assertOk()
            ->assertSee('System Settings')->assertSee('File upload limits')->assertSee('upload_max_filesize');
        // Other roles are sent away (the role middleware redirects to their own dashboard).
        $this->actingAs($this->admin)->get(route('superadmin.settings.index'))->assertRedirect();
        $this->saveSystem('general', [])->assertRedirect();
        $this->actingAs($this->admin)->put(route('superadmin.settings.update', 'general'), ['platform_name' => 'Hacked'])->assertRedirect();
        $this->assertNull(app(PlatformSettings::class)->get('platform_name'));
        $this->actingAs($this->super)->put('/superadmin/settings/secrets', [])->assertNotFound();
    }

    public function test_general_settings_apply_and_reset(): void
    {
        $default = config('app.name');
        $this->saveSystem('general', ['platform_name' => 'SkillHub', 'support_email' => 'help@skillhub.test'])->assertSessionHasNoErrors();

        $this->assertSame('SkillHub', config('app.name'));
        $this->assertSame('SkillHub', config('mail.from.name')); // follows the platform name
        auth()->logout();
        $this->get(route('login'))->assertOk()->assertSee('help@skillhub.test');

        $this->saveSystem('general', ['platform_name' => '', 'support_email' => 'not-an-email'])->assertSessionHasErrors('support_email');
        $this->saveSystem('general', ['platform_name' => '', 'support_email' => ''])->assertSessionHasNoErrors();
        $this->assertSame($default, config('app.name'));
        $this->assertNull(config('lms.support_email'));
        $this->assertSame(0, Setting::count());
    }

    public function test_platform_smtp_is_encrypted_and_applied(): void
    {
        $this->saveSystem('email', [
            'mail_host' => 'smtp.platform.test', 'mail_port' => 465, 'mail_username' => 'mailer',
            'mail_password' => 's3cret!', 'mail_encryption' => 'ssl', 'mail_from_address' => 'noreply@platform.test',
        ])->assertSessionHasNoErrors();

        $this->assertSame('smtp.platform.test', config('mail.mailers.smtp.host'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('s3cret!', config('mail.mailers.smtp.password'));
        $this->assertSame('noreply@platform.test', config('mail.from.address'));
        $this->assertNotSame('s3cret!', Setting::find('mail_password')->value); // stored encrypted
        $this->assertSame('array', config('mail.default')); // tests never switch to real SMTP

        // Blank password keeps the saved one; the page never shows it.
        $this->saveSystem('email', ['mail_host' => 'smtp.platform.test', 'mail_port' => 587]);
        $this->assertSame('s3cret!', app(PlatformSettings::class)->get('mail_password'));
        $this->actingAs($this->super)->get(route('superadmin.settings.index'))->assertOk()->assertDontSee('s3cret!')->assertSee('(saved)');

        $this->saveSystem('email', ['mail_host' => 'smtp.platform.test', 'clear_mail_password' => 1]);
        $this->assertNull(app(PlatformSettings::class)->get('mail_password'));

        $this->actingAs($this->super)->post(route('superadmin.settings.test-email'), ['test_email' => 'me@example.com'])
            ->assertSessionHasNoErrors()->assertSessionHas('success');
    }

    public function test_upload_limits_are_enforced(): void
    {
        Storage::fake('public');
        $this->saveSystem('uploads', ['upload_video_kb' => 1024, 'upload_avatar_kb' => 0.1, 'storage_quota_mb' => 500])->assertSessionHasNoErrors();

        $this->assertSame(1024 * 1024, config('lms.uploads.max_kb.video'));
        $this->assertSame(102, config('lms.uploads.max_kb.avatar'));
        $this->assertSame(500, config('lms.storage_quota_mb'));
        $this->assertContains('max:' . 1024 * 1024, config('livewire.temporary_file_upload.rules'));

        // A 200 KB avatar is now too big.
        $this->actingAs($this->student)->patch(route('student.profile.update'), [
            'name' => 'Student', 'email' => $this->student->email,
            'avatar' => UploadedFile::fake()->image('me.jpg')->size(200),
        ])->assertSessionHasErrors('avatar');

        $this->saveSystem('uploads', ['upload_video_kb' => 0])->assertSessionHasErrors('upload_video_kb');
        $this->actingAs($this->admin)->get(route('admin.media.index'))->assertOk();
    }

    public function test_date_format_timezone_and_inputs(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-12-15 08:00:00', 'UTC'));
        $this->assertSame('UTC', config('app.timezone'));

        // Platform default
        $this->saveSystem('regional', ['date_format' => 'd/m/Y', 'time_format' => 'H:i', 'timezone' => 'Asia/Kolkata'])->assertSessionHasNoErrors();
        $this->actingAs($this->admin);
        $this->assertSame('15/12/2026 13:30', Regional::datetime(now()));

        // Organization override wins.
        $this->saveOrg(['date_format' => 'j M Y', 'time_format' => 'g:i A', 'timezone' => 'Europe/London'])->assertSessionHasNoErrors();
        $this->admin->refresh();
        $this->actingAs($this->admin);
        $this->assertSame('15 Dec 2026 8:00 AM', Regional::datetime(now()));

        // The user's own timezone wins over the organization.
        $this->actingAs($this->student)->put(route('preferences.regional.update'), ['timezone' => 'America/New_York'])->assertSessionHasNoErrors();
        $this->actingAs($this->student->fresh());
        $this->assertSame('15 Dec 2026 3:00 AM', Regional::datetime(now()));
        $this->actingAs($this->student)->put(route('preferences.regional.update'), ['timezone' => 'Mars/Base'])->assertSessionHasErrors('timezone');

        // A date typed into a form is read in the viewer's timezone (London = UTC in Dec, so use Kolkata).
        $this->saveOrg(['timezone' => 'Asia/Kolkata']);
        $this->actingAs($this->admin->fresh())->post(route('admin.announcements.store'), [
            'audience' => 'everyone', 'title' => 'Ends soon', 'body' => 'x', 'expires_at' => '2026-12-20T10:00',
        ])->assertSessionHasNoErrors();
        $this->assertSame('2026-12-20 04:30:00', Announcement::firstOrFail()->expires_at->format('Y-m-d H:i:s'));
        $this->actingAs($this->admin->fresh())->get(route('admin.announcements.edit', Announcement::first()))
            ->assertOk()->assertSee('value="2026-12-20T10:00"', false);

        // Pages show the converted, formatted date.
        $this->actingAs($this->admin->fresh())->get(route('admin.announcements.show', Announcement::first()))->assertOk()->assertSee('20 Dec 2026');
    }

    public function test_language_settings(): void
    {
        $this->assertArrayHasKey('hi', Regional::installedLanguages());

        // Not enabled yet: an organization can't pick it.
        $this->saveOrg(['locale' => 'hi'])->assertSessionHasErrors('locale');

        $this->saveSystem('language', ['locale' => 'en', 'languages' => ['hi']])->assertSessionHasNoErrors();
        $this->assertEqualsCanonicalizing(['en', 'hi'], config('lms.display.languages'));
        $this->saveSystem('language', ['locale' => 'xx'])->assertSessionHasErrors('locale');

        $this->saveOrg(['locale' => 'hi'])->assertSessionHasNoErrors();
        $this->actingAs($this->student->fresh())->get(route('student.dashboard'))->assertOk()
            ->assertSee('डैशबोर्ड')->assertSee('lang="hi"', false);

        // The user's own choice wins.
        $this->actingAs($this->student)->put(route('preferences.regional.update'), ['locale' => 'en']);
        $this->actingAs($this->student->fresh())->get(route('student.dashboard'))->assertOk()->assertDontSee('डैशबोर्ड');

        // Switching the language off falls everyone back to the default.
        $this->saveSystem('language', ['locale' => 'en', 'languages' => []]);
        $this->actingAs($this->admin->fresh())->get(route('admin.dashboard'))->assertOk()->assertSee('lang="en"', false);
    }

    /* ---------- 12.2 Organization settings ---------- */

    public function test_font_choice(): void
    {
        $this->saveOrg(['font_family' => 'poppins'])->assertSessionHasNoErrors();
        $this->actingAs($this->teacher)->get(route('teacher.dashboard'))->assertOk()
            ->assertSee('fonts.bunny.net/css?family=poppins', false)->assertSee("font-family: 'Poppins'", false);

        $this->saveOrg(['font_family' => 'comic-sans'])->assertSessionHasErrors('font_family');
        $this->saveOrg(['font_family' => 'figtree']);
        $this->assertNull($this->org->fresh()->font_family);
        $this->actingAs($this->admin->fresh())->get(route('admin.settings.index'))->assertOk()->assertDontSee("font-family: 'Poppins'", false);
    }

    public function test_custom_domain_setup_and_sign_in(): void
    {
        $this->saveOrg(['custom_domain' => 'https://Learn.DemoSchool.test/login'])->assertSessionHasNoErrors();
        $this->assertSame('learn.demoschool.test', $this->org->fresh()->custom_domain);
        $this->actingAs($this->admin->fresh())->get(route('admin.settings.index'))->assertOk()->assertSee('Waiting');

        // Other organizations can't take it; the platform host and junk are refused.
        $other = Organization::create(['name' => 'Other School', 'status' => 'active']);
        $otherAdmin = $this->makeUser('org_admin', $other);
        $this->actingAs($otherAdmin)->put(route('admin.settings.update'), ['name' => 'Other School', 'custom_domain' => 'learn.demoschool.test'])
            ->assertSessionHasErrors('custom_domain');
        $this->actingAs($otherAdmin)->put(route('admin.settings.update'), ['name' => 'Other School', 'custom_domain' => 'localhost.'])
            ->assertSessionHasErrors('custom_domain');
        $this->actingAs($otherAdmin)->put(route('admin.settings.update'), ['name' => 'Other School', 'custom_domain' => 'not a domain'])
            ->assertSessionHasErrors('custom_domain');

        // The login page on that domain carries the organization's name, and marks it working.
        auth()->logout();
        $this->get('http://learn.demoschool.test/login')->assertOk()->assertSee('Demo School');
        $this->assertNotNull($this->org->fresh()->custom_domain_verified_at);

        // Only members sign in there.
        $this->post('http://learn.demoschool.test/login', ['email' => $otherAdmin->email, 'password' => 'password'])->assertSessionHasErrors('email');
        $this->assertGuest();
        $this->post('http://learn.demoschool.test/login', ['email' => $this->student->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($this->student);

        // Removing the domain resets it.
        $this->saveOrg(['custom_domain' => ''])->assertSessionHasNoErrors();
        $this->assertNull($this->org->fresh()->custom_domain);
        $this->assertNull($this->org->fresh()->custom_domain_verified_at);
    }

    public function test_settings_pages_render_for_each_role(): void
    {
        $this->actingAs($this->admin)->get(route('admin.settings.index'))->assertOk()
            ->assertSee('Language & Region', false)->assertSee('Custom Domain', false)->assertSee('Platform default');
        $this->actingAs($this->student)->get(route('student.profile'))->assertOk()->assertSee('Language &amp; region', false);
        $this->actingAs($this->teacher)->get(route('profile.edit'))->assertOk()->assertSee('Use organization default');
    }
}
