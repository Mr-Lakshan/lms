<?php

namespace Tests\Feature\Lms;

use App\Models\ActivityLog;
use App\Models\Conversation;
use App\Models\DeletionRequest;
use App\Models\Enrollment;
use App\Models\Message;
use App\Models\User;
use App\Services\PlatformSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;
use ZipArchive;

class PrivacyBackupPhase14Test extends TestCase
{
    use RefreshDatabase, CreatesLmsData;

    private string $testFile;

    protected function setUp(): void
    {
        parent::setUp();
        Mail::fake();
        $this->setUpOrganization();
        $this->testFile = storage_path('app/public/phpunit-backup-check/sample.txt');
    }

    protected function tearDown(): void
    {
        foreach (glob(storage_path('app/backups') . '/backup-*.zip') ?: [] as $zip) {
            unlink($zip);
        }
        @unlink($this->testFile);
        @rmdir(dirname($this->testFile));
        parent::tearDown();
    }

    /* ---------- Encryption & secure connection ---------- */

    public function test_phone_numbers_are_encrypted_at_rest(): void
    {
        $this->student->update(['phone' => '+91 98765 43210']);
        $raw = DB::table('users')->where('id', $this->student->id)->value('phone');
        $this->assertNotSame('+91 98765 43210', $raw);
        $this->assertSame('+91 98765 43210', $this->student->fresh()->phone);

        // The migration encrypts numbers saved before this update, once.
        DB::table('users')->where('id', $this->teacher->id)->update(['phone' => '011-2345678']);
        $migration = require database_path('migrations/2026_12_29_000001_create_privacy_tables.php');
        $migration->up();
        $migration->up(); // running again doesn't encrypt twice
        $this->assertSame('011-2345678', $this->teacher->fresh()->phone);
        $this->assertSame('+91 98765 43210', $this->student->fresh()->phone);
    }

    public function test_security_headers_and_https_setting(): void
    {
        $this->get('/login')->assertOk()
            ->assertHeader('X-Content-Type-Options', 'nosniff')->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin')->assertHeaderMissing('Strict-Transport-Security');

        $super = $this->makeUser('super_admin');
        $this->actingAs($super)->put(route('superadmin.settings.update', 'security'), ['force_https' => 1, 'privacy_policy_url' => 'https://platform.test/privacy'])->assertSessionHasNoErrors();
        auth()->logout();

        $this->get('http://localhost/login')->assertStatus(301)->assertRedirect('https://localhost/login');
        $this->get('https://localhost/login')->assertOk()->assertHeader('Strict-Transport-Security', 'max-age=31536000');
        // Behind a proxy that already handled https
        $this->withHeaders(['X-Forwarded-Proto' => 'https'])->get('http://localhost/login')->assertOk();
        // Form posts aren't redirected (they would lose their data).
        $this->post('http://localhost/login', ['email' => 'x@y.z', 'password' => 'nope'])->assertStatus(302)->assertSessionHasErrors();

        // Never on a developer's own computer.
        $this->app['env'] = 'local';
        $this->get('http://localhost/login')->assertOk();
    }

    /* ---------- GDPR ---------- */

    public function test_user_downloads_their_data(): void
    {
        $course = $this->makeCourse(['title' => 'Biology']);
        Enrollment::create(['user_id' => $this->student->id, 'course_id' => $course->id]);
        $conversation = Conversation::create(['organization_id' => $this->org->id, 'subject' => 'Hi', 'created_by' => $this->student->id]);
        Message::create(['conversation_id' => $conversation->id, 'user_id' => $this->student->id, 'body' => 'Can you help me?']);
        $this->student->update(['phone' => '12345']);
        app(\App\Security\TwoFactor::class)->enable($this->student->fresh(), \App\Security\Totp::generateSecret());

        $this->actingAs($this->student)->get(route('student.profile'))->assertOk()->assertSee(route('privacy.show'));
        $this->actingAs($this->student)->get(route('privacy.show'))->assertOk()->assertSee('Download my data');

        $json = $this->actingAs($this->student)->get(route('privacy.export'))->assertOk()->streamedContent();
        $data = json_decode($json, true);
        $this->assertSame($this->student->email, $data['profile']['email']);
        $this->assertSame('12345', $data['profile']['phone']);
        $this->assertSame('Biology', $data['courses'][0]['course_title']);
        $this->assertSame('Can you help me?', $data['messages_you_sent'][0]['body']);
        $this->assertStringNotContainsString('two_factor_secret', $json);
        $this->assertStringNotContainsString('"password"', $json);
        $this->assertSame(1, ActivityLog::where('action', 'privacy.export')->count());

        // Admins can download it for users of their organization only.
        $this->actingAs($this->admin)->get(route('admin.users.personal-data', $this->student))->assertOk();
        $other = $this->makeUser('student', \App\Models\Organization::create(['name' => 'Other', 'status' => 'active']));
        $this->actingAs($this->admin)->get(route('admin.users.personal-data', $other))->assertForbidden();
    }

    public function test_deletion_request_reject_then_approve_anonymizes(): void
    {
        $course = $this->makeCourse(['title' => 'Chemistry']);
        $enrollment = Enrollment::create(['user_id' => $this->student->id, 'course_id' => $course->id, 'status' => 'completed', 'completed_at' => now()]);
        $certificate = app(\App\Services\CertificateService::class)->issue($enrollment);
        $conversation = Conversation::create(['organization_id' => $this->org->id, 'subject' => 'Hi', 'created_by' => $this->student->id]);
        $message = Message::create(['conversation_id' => $conversation->id, 'user_id' => $this->student->id, 'body' => 'My home address is 12 Park Road']);
        DB::table('ai_chat_messages')->insert(['organization_id' => $this->org->id, 'user_id' => $this->student->id, 'role' => 'user', 'content' => 'hello', 'created_at' => now(), 'updated_at' => now()]);
        $this->student->update(['phone' => '999']);
        $email = $this->student->email;

        // Ask (password needed), only once.
        $this->actingAs($this->student)->post(route('privacy.delete-request'), ['password' => 'wrong'])->assertSessionHasErrors('password');
        $this->actingAs($this->student)->post(route('privacy.delete-request'), ['password' => 'password', 'reason' => 'Leaving the school'])->assertRedirect(route('privacy.show'));
        $this->actingAs($this->student)->post(route('privacy.delete-request'), ['password' => 'password'])->assertSessionHas('error');
        $this->assertSame(1, DeletionRequest::count());
        $this->assertSame(['privacy'], $this->admin->fresh()->notifications()->get()->pluck('data.type')->all());
        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk()->assertSee('1 deletion request');
        $this->actingAs($this->admin)->get(route('admin.privacy.index'))->assertOk()->assertSee('Leaving the school');

        // Decline with a reason → the student is told.
        $request = DeletionRequest::first();
        $this->actingAs($this->admin)->post(route('admin.privacy.reject', $request), [])->assertSessionHasErrors('note');
        $this->actingAs($this->admin)->post(route('admin.privacy.reject', $request), ['note' => 'Fees are still pending'])->assertSessionHas('success');
        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertContains('privacy', $this->student->fresh()->notifications()->get()->pluck('data.type')->all());
        $this->actingAs($this->student)->get(route('privacy.show'))->assertSee('Fees are still pending');

        // Ask again, cancel, ask again, approve.
        $this->actingAs($this->student)->post(route('privacy.delete-request'), ['password' => 'password']);
        $this->actingAs($this->student)->delete(route('privacy.cancel-request'));
        $this->assertSame('cancelled', DeletionRequest::latest('id')->first()->status);
        $this->actingAs($this->student)->post(route('privacy.delete-request'), ['password' => 'password']);
        $request = DeletionRequest::pending()->firstOrFail();

        $this->actingAs($this->admin)->post(route('admin.privacy.approve', $request))->assertSessionHas('success');

        $user = $this->student->fresh();
        $this->assertSame("Deleted user #{$user->id}", $user->name);
        $this->assertSame("deleted-{$user->id}@deleted.invalid", $user->email);
        $this->assertNull($user->phone);
        $this->assertFalse((bool) $user->is_active);
        $this->assertSame('approved', $request->fresh()->status);
        $this->assertSame('[deleted]', $message->fresh()->body);
        $this->assertSame(0, DB::table('ai_chat_messages')->where('user_id', $user->id)->count());
        $this->assertSame(0, $user->notifications()->count());
        $this->assertSame('Deleted user', $certificate->fresh()->student_name);
        $this->assertNotNull($certificate->fresh()->revoked_at);
        $this->assertTrue(Enrollment::whereKey($enrollment->id)->exists()); // results kept
        Mail::assertSent(\App\Mail\AccountDeletedMail::class, fn ($m) => $m->hasTo($email));
        $this->assertSame(1, ActivityLog::where('action', 'user.erased')->count());

        // Can't sign in any more.
        auth()->logout();
        $this->post('/login', ['email' => $email, 'password' => 'password'])->assertSessionHasErrors();
        $this->assertGuest();
    }

    public function test_admin_deletes_personal_data_directly_and_admins_cannot_request(): void
    {
        // A submitted file (private disk) is removed too.
        \Illuminate\Support\Facades\Storage::fake(\App\Models\Assignment::DISK);
        $course = $this->makeCourse();
        $lesson = $this->makeLesson($course, ['content_type' => 'assignment', 'is_published' => true]);
        $assignment = \App\Models\Assignment::create(['course_id' => $course->id, 'lesson_id' => $lesson->id, 'title' => 'Essay', 'submission_type' => 'file', 'max_marks' => 10, 'is_published' => true]);
        \Illuminate\Support\Facades\Storage::disk(\App\Models\Assignment::DISK)->put('assignments/1/submissions/x/essay.pdf', 'pdf');
        \App\Models\AssignmentSubmission::create(['assignment_id' => $assignment->id, 'user_id' => $this->teacher->id, 'status' => 'graded', 'final_marks' => 7,
            'files' => [['name' => 'essay.pdf', 'path' => 'assignments/1/submissions/x/essay.pdf', 'size' => 3]]]);

        $this->actingAs($this->admin)->get(route('admin.users.edit', $this->teacher))->assertOk()->assertSee('Delete personal data');
        $this->actingAs($this->admin)->post(route('admin.users.erase', $this->teacher), ['confirm' => 'delete'])->assertSessionHasErrors('confirm');
        $this->actingAs($this->admin)->post(route('admin.users.erase', $this->teacher), ['confirm' => 'DELETE'])->assertRedirect(route('admin.users.index'));
        $this->assertStringStartsWith('Deleted user #', $this->teacher->fresh()->name);
        \Illuminate\Support\Facades\Storage::disk(\App\Models\Assignment::DISK)->assertMissing('assignments/1/submissions/x/essay.pdf');
        $this->assertEquals(7, (float) \App\Models\AssignmentSubmission::first()->final_marks); // the mark stays

        $otherAdmin = $this->makeUser('org_admin', $this->org);
        $this->actingAs($this->admin)->post(route('admin.users.erase', $otherAdmin), ['confirm' => 'DELETE'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('admin.users.erase', $this->admin), ['confirm' => 'DELETE'])->assertForbidden();
        $this->actingAs($this->admin)->post(route('privacy.delete-request'), ['password' => 'password'])->assertForbidden();
        $this->actingAs($this->admin)->get(route('privacy.show'))->assertOk()->assertSee('deleted by the platform owner');
    }

    public function test_cookie_notice_and_privacy_policy_links(): void
    {
        $this->get('/login')->assertOk()->assertSee('lms-cookie-notice')->assertDontSee('Privacy policy');

        app(PlatformSettings::class)->save(['privacy_policy_url' => 'https://platform.test/privacy']);
        $this->get('/login')->assertSee('https://platform.test/privacy');

        $this->actingAs($this->admin)->put(route('admin.settings.update'), ['name' => $this->org->name, 'privacy_policy_url' => 'https://school.test/privacy'])->assertSessionHasNoErrors();
        $this->assertSame('https://school.test/privacy', $this->org->fresh()->privacy_policy_url);
        $this->actingAs($this->student->fresh())->get(route('privacy.show'))->assertSee('https://school.test/privacy');
        $this->actingAs($this->student->fresh())->get(route('student.dashboard'))->assertSee('https://school.test/privacy');

        // After "OK" the notice is gone.
        $this->withUnencryptedCookie('lms_cookies_ok', '1')->get(route('student.dashboard'))->assertOk()->assertDontSee('lms-cookie-notice');
    }

    /* ---------- Backups ---------- */

    public function test_backup_contains_database_and_files_and_can_be_restored(): void
    {
        @mkdir(dirname($this->testFile), 0777, true);
        file_put_contents($this->testFile, 'uploaded file content');
        $this->makeCourse(['title' => "O'Reilly \"quotes\" course"]);
        $super = $this->makeUser('super_admin');

        $this->actingAs($this->admin)->get(route('superadmin.backups.index'))->assertRedirect();
        $this->actingAs($super)->get(route('superadmin.backups.index'))->assertOk()->assertSee('No backups yet');
        $this->actingAs($super)->post(route('superadmin.backups.run'))->assertSessionHas('success');

        $backup = app(\App\Services\BackupService::class)->list()->first();
        $this->assertNotNull($backup);
        $zip = new ZipArchive();
        $this->assertTrue($zip->open($backup['path']) === true);
        $sql = $zip->getFromName('database.sql');
        $this->assertSame('uploaded file content', $zip->getFromName('files/public/phpunit-backup-check/sample.txt'));
        $manifest = json_decode($zip->getFromName('backup.json'), true);
        $zip->close();
        $this->assertFalse($manifest['encrypted']);
        $this->assertStringContainsString('CREATE TABLE', $sql);

        // The SQL really restores: load it into an empty database and compare.
        if (DB::connection()->getDriverName() !== 'sqlite') {
            $this->assertStringContainsString('INSERT INTO `users`', $sql);
            $this->assertStringContainsString('SET FOREIGN_KEY_CHECKS=0', $sql);
            $this->restoreIntoMysql($sql);

            return;
        }
        $restored = new \PDO('sqlite::memory:');
        $restored->exec($sql);
        $this->assertSame(User::count(), (int) $restored->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertSame("O'Reilly \"quotes\" course", $restored->query("SELECT title FROM courses WHERE title LIKE 'O%'")->fetchColumn());
        $this->assertSame(0, (int) $restored->query('SELECT COUNT(*) FROM sessions')->fetchColumn());

        $this->actingAs($super)->get(route('superadmin.backups.index'))->assertOk()->assertSee($backup['name']);
        $this->actingAs($super)->get(route('superadmin.backups.download', $backup['name']))->assertOk()->assertHeader('content-type', 'application/zip');
        $this->actingAs($super)->get('/superadmin/backups/backup-2020-01-01-000000.zip')->assertNotFound();
        $this->actingAs($super)->get('/superadmin/backups/..%2F.env')->assertNotFound();
        $this->assertSame(['backup.created', 'backup.downloaded'], ActivityLog::where('action', 'like', 'backup.%')->orderBy('id')->pluck('action')->all());
    }

    /** MySQL test runs: load the dump into a scratch database (if the test user may create one). */
    private function restoreIntoMysql(string $sql): void
    {
        $pdo = DB::connection()->getPdo();
        try {
            $pdo->exec('CREATE DATABASE IF NOT EXISTS lms_restore_check');
        } catch (\Throwable) {
            $this->markTestIncomplete('No permission to create a scratch database for the restore check.');
        }
        $scratch = new \PDO('mysql:host=' . config('database.connections.mysql.host') . ';dbname=lms_restore_check;charset=utf8mb4',
            config('database.connections.mysql.username'), config('database.connections.mysql.password'));
        $scratch->exec($sql);
        $this->assertSame(User::count(), (int) $scratch->query('SELECT COUNT(*) FROM users')->fetchColumn());
        $this->assertSame("O'Reilly \"quotes\" course", $scratch->query("SELECT title FROM courses WHERE title LIKE 'O%'")->fetchColumn());
        $pdo->exec('DROP DATABASE lms_restore_check');
    }

    public function test_backup_password_keep_count_and_nightly_switch(): void
    {
        $super = $this->makeUser('super_admin');
        $this->actingAs($super)->put(route('superadmin.backups.settings'), ['backup_keep' => 2, 'backup_enabled' => 1, 'backup_files' => 0, 'backup_password' => 'short'])->assertSessionHasErrors('backup_password');
        $this->actingAs($super)->put(route('superadmin.backups.settings'), ['backup_keep' => 2, 'backup_enabled' => 1, 'backup_files' => 0, 'backup_password' => 'Sup3rSecret!'])->assertSessionHasNoErrors();
        $this->assertStringNotContainsString('Sup3rSecret!', (string) DB::table('settings')->where('key', 'backup_password')->value('value'));

        $this->artisan('lms:backup')->expectsOutputToContain('Backup made')->assertSuccessful();
        $first = app(\App\Services\BackupService::class)->list()->first();
        $zip = new ZipArchive();
        $zip->open($first['path']);
        $this->assertFalse($zip->getFromName('database.sql')); // locked
        $zip->setPassword('Sup3rSecret!');
        $this->assertStringContainsString('CREATE TABLE', $zip->getFromName('database.sql'));
        $this->assertTrue(json_decode($zip->getFromName('backup.json'), true)['encrypted']);
        $this->assertSame(0, json_decode($zip->getFromName('backup.json'), true)['files']);
        $zip->close();

        // Keeps the newest 2.
        foreach ([1, 2] as $i) {
            $this->travel($i)->seconds();
            $this->artisan('lms:backup')->assertSuccessful();
        }
        $this->assertCount(2, app(\App\Services\BackupService::class)->list());

        // Nightly off: the scheduled command does nothing, --force still works.
        $this->actingAs($super)->put(route('superadmin.backups.settings'), ['backup_keep' => 5]);
        $this->artisan('lms:backup')->expectsOutputToContain('switched off')->assertSuccessful();
        $this->travel(5)->seconds();
        $this->artisan('lms:backup --force')->expectsOutputToContain('Backup made')->assertSuccessful();
        $this->assertCount(3, app(\App\Services\BackupService::class)->list());

        $name = app(\App\Services\BackupService::class)->list()->first()['name'];
        $this->actingAs($super)->delete(route('superadmin.backups.destroy', $name))->assertSessionHas('success');
        $this->assertCount(2, app(\App\Services\BackupService::class)->list());
    }
}
