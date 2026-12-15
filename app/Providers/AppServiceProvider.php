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
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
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
        View::composer(['orgadmin.*', 'teacher.*', 'messages.*', 'announcements.*', 'notifications.*', 'forum.*', 'quiz.history'], function ($view) {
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
