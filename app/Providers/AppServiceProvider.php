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
        // Pages shared by org admins, teachers (and for messages/announcements, students)
        // use the signed-in user's own layout and home link.
        View::composer(['orgadmin.*', 'teacher.*', 'messages.*', 'announcements.*', 'quiz.history'], function ($view) {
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
