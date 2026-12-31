<?php

namespace App\Providers;

use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(\App\Services\PlatformSettings::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // System Settings (super admin) override config/*.php values.
        $this->app->make(\App\Services\PlatformSettings::class)->apply();

        // Phase 14.2: keep cached dashboard / analytics numbers in step with the data.
        foreach ([\App\Models\User::class, \App\Models\Course::class, \App\Models\Enrollment::class, \App\Models\QuizAttempt::class,
            \App\Models\AssignmentSubmission::class, \App\Models\Certificate::class, \App\Models\Payment::class, \App\Models\Subscription::class] as $model) {
            $model::observe(\App\Observers\OrgCacheObserver::class);
        }

        // Activity log (Phase 14.1): course and organization settings changes, from wherever they happen.
        \App\Models\Course::observe(\App\Observers\ActivityObserver::class);
        \App\Models\Organization::observe(\App\Observers\ActivityObserver::class);

        // Activity log (Phase 14.1): sign-in events that happen outside our controllers.
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Failed::class, function ($event) {
            $email = (string) ($event->credentials['email'] ?? '');
            \App\Support\ActivityLog::record('auth.login_failed', $event->user, 'Failed sign-in' . ($email !== '' ? ' as ' . $email : ''),
                user: $event->user instanceof \App\Models\User ? $event->user : null);
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\Lockout::class, function ($event) {
            $email = (string) $event->request->input('email');
            $user = $email !== '' ? \App\Models\User::where('email', $email)->first() : null;
            \App\Support\ActivityLog::record('auth.lockout', $user, 'Sign-in blocked after too many tries' . ($email !== '' ? ' for ' . $email : ''), user: $user);
        });
        \Illuminate\Support\Facades\Event::listen(\Illuminate\Auth\Events\PasswordReset::class, fn ($event) =>
            \App\Support\ActivityLog::record('auth.password_reset', $event->user, 'Reset password by email', user: $event->user));

        // Dates in the viewer's timezone and chosen format (see App\Support\Regional).
        \Illuminate\Support\Facades\Blade::directive('date', fn ($e) => "<?php echo e(\\App\\Support\\Regional::date({$e})); ?>");
        \Illuminate\Support\Facades\Blade::directive('datetime', fn ($e) => "<?php echo e(\\App\\Support\\Regional::datetime({$e})); ?>");
        \Illuminate\Support\Facades\Blade::directive('time', fn ($e) => "<?php echo e(\\App\\Support\\Regional::time({$e})); ?>");

        // Bell in the top bar: unread count + latest notifications.
        View::composer('partials.notification-bell', function ($view) {
            $user = auth()->user();
            $view->with([
                'bellUnread' => $user ? $user->unreadNotifications()->count() : 0,
                'bellItems' => $user ? $user->notifications()->latest()->take(8)->get() : collect(),
            ]);
        });

        // Pages shared by org admins, teachers and (for messages, announcements, notifications,
        // forum) students use the signed-in user's own layout and home link.
        View::composer(['orgadmin.*', 'teacher.*', 'messages.*', 'announcements.*', 'notifications.*', 'forum.*', 'leaderboard.*', 'quiz.history'], function ($view) {
            $role = auth()->user()?->role;

            $view->with('panelLayout', match ($role) {
                'teacher' => 'layouts.teacher',
                'student' => 'layouts.student',
                default => 'layouts.orgadmin',
            });

            $view->with('panelHome', match ($role) {
                'teacher' => route('teacher.dashboard'),
                'student' => route('student.dashboard'),
                default => route('admin.dashboard'),
            });
        });
    }
}
