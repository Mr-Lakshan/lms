<?php

use App\Http\Controllers\ProfileController;
use App\Http\Controllers\SuperAdmin\DashboardController as SuperAdminDashboard;
use App\Http\Controllers\SuperAdmin\OrganizationController;
use App\Http\Controllers\CertificateVerificationController;
use App\Http\Controllers\AnnouncementController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ForumController;
use App\Http\Controllers\OrgAdmin\AnalyticsController;
use App\Http\Controllers\OrgAdmin\ReportController;
use App\Http\Controllers\AssignmentFileController;
use App\Http\Controllers\OrgAdmin\AssignmentController;
use App\Http\Controllers\Student\AssignmentController as StudentAssignmentController;
use App\Http\Controllers\Student\ReportController as StudentReportController;
use App\Http\Controllers\MessageController;
use App\Http\Controllers\OrgAdmin\CourseController;
use App\Http\Controllers\Student\CertificateController as StudentCertificateController;
use App\Http\Controllers\Student\CourseController as StudentCourseController;
use App\Http\Controllers\Student\ProfileController as StudentProfileController;
use App\Http\Controllers\OrgAdmin\DashboardController;
use App\Http\Controllers\OrgAdmin\GradingController;
use App\Http\Controllers\OrgAdmin\MediaController;
use App\Http\Controllers\OrgAdmin\SettingsController;
use App\Http\Controllers\OrgAdmin\UserController;
use App\Http\Controllers\Teacher\DashboardController as TeacherDashboard;
use App\Http\Controllers\Student\DashboardController as StudentDashboard;
use App\Http\Controllers\QuizController;
use App\Livewire\TakeQuiz;
use App\Models\Course;  // 🆕 Import Course Model
use App\Models\Lesson;  // 🆕 Import Course Model
use App\Models\Quiz;
use App\Services\QuestionImporter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Auth;

Route::get('/', function () {
    return view('welcome');
});

// Redirect after login based on role
Route::get('/dashboard', function () {
    $user = Auth::user();
    return match ($user->role) {
        'super_admin' => redirect()->route('superadmin.dashboard'),
        'org_admin' => redirect()->route('admin.dashboard'),
        'teacher' => redirect()->route('teacher.dashboard'),
        'student' => redirect()->route('student.dashboard'),
        default => redirect()->route('login'),
    };
})->middleware(['auth', 'verified'])->name('dashboard');

// Super Admin Routes
Route::middleware(['auth', 'role:super_admin'])->prefix('superadmin')->name('superadmin.')->group(function () {
    Route::get('/activity', [\App\Http\Controllers\ActivityLogController::class, 'index'])->name('activity.index');
    Route::get('/activity/export', [\App\Http\Controllers\ActivityLogController::class, 'export'])->name('activity.export');
    // Backups (Phase 14.1)
    Route::prefix('backups')->name('backups.')->controller(\App\Http\Controllers\SuperAdmin\BackupController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::put('/settings', 'update')->name('settings');
        Route::post('/', 'run')->middleware('throttle:5,1')->name('run');
        Route::get('/{name}', 'download')->where('name', 'backup-[0-9-]+\.zip')->name('download');
        Route::delete('/{name}', 'destroy')->where('name', 'backup-[0-9-]+\.zip')->name('destroy');
    });
    Route::get('/dashboard', [SuperAdminDashboard::class, 'index'])->name('dashboard');
    Route::resource('organizations', OrganizationController::class);

    // System Settings (platform defaults)
    Route::get('/settings', [\App\Http\Controllers\SuperAdmin\SettingsController::class, 'index'])->name('settings.index');
    Route::post('/settings/test-email', [\App\Http\Controllers\SuperAdmin\SettingsController::class, 'testEmail'])->name('settings.test-email');
    Route::post('/settings/test-ai', [\App\Http\Controllers\SuperAdmin\SettingsController::class, 'testAi'])->name('settings.test-ai');
    Route::post('/settings/clear-cache', [\App\Http\Controllers\SuperAdmin\SettingsController::class, 'clearCache'])->name('settings.clear-cache');
    Route::put('/settings/{section}', [\App\Http\Controllers\SuperAdmin\SettingsController::class, 'update'])
        ->whereIn('section', ['general', 'email', 'uploads', 'regional', 'language', 'ai', 'security', 'performance'])->name('settings.update');
});

// Teacher Routes
Route::middleware(['auth', 'role:teacher'])->prefix('teacher')->name('teacher.')->group(function () {
    Route::get('/dashboard', [TeacherDashboard::class, 'index'])->name('dashboard');
});

// Student Routes
Route::middleware(['auth', 'role:student'])->prefix('student')->name('student.')->group(function () {
    Route::get('/dashboard', [StudentDashboard::class, 'index'])->name('dashboard');

    // Payments (Phase 13.3): buy courses and plans, billing
    Route::controller(\App\Http\Controllers\Student\CheckoutController::class)->group(function () {
        Route::post('/courses/{course}/buy', 'buyCourse')->middleware('throttle:10,1')->name('courses.buy');
        Route::post('/courses/{course}/enroll-with-plan', 'enrollWithPlan')->name('courses.enroll-plan');
        Route::get('/plans', 'plans')->name('plans');
        Route::post('/plans/{plan}/buy', 'buyPlan')->middleware('throttle:10,1')->name('plans.buy');
        Route::get('/billing', 'billing')->name('billing');
        Route::get('/invoices/{invoice}', 'invoice')->name('invoices.download');
    });

    // Live classes (Phase 13.2)
    Route::get('/live-classes', [\App\Http\Controllers\Student\LiveClassController::class, 'index'])->name('live-classes.index');
    Route::get('/live-classes/{liveClass}', [\App\Http\Controllers\Student\LiveClassController::class, 'show'])->name('live-classes.show');
    Route::post('/live-classes/{liveClass}/join', [\App\Http\Controllers\Student\LiveClassController::class, 'join'])->name('live-classes.join');

    // Gamification: points, level, badges, rewards
    Route::get('/achievements', [\App\Http\Controllers\Student\AchievementsController::class, 'index'])->name('achievements');
    Route::get('/rewards', [\App\Http\Controllers\Student\AchievementsController::class, 'rewards'])->name('rewards');
    Route::post('/rewards/{reward}/redeem', [\App\Http\Controllers\Student\AchievementsController::class, 'redeem'])
        ->middleware('throttle:10,1')->name('rewards.redeem');

    // Course catalog, enrollment and learning
    // Study assistant chat (Phase 13.5)
    Route::get('/assistant', [\App\Http\Controllers\Student\AiChatController::class, 'history'])->name('assistant.history');
    Route::post('/assistant', [\App\Http\Controllers\Student\AiChatController::class, 'send'])->name('assistant.send');
    Route::delete('/assistant', [\App\Http\Controllers\Student\AiChatController::class, 'clear'])->name('assistant.clear');

    Route::get('/courses', [StudentCourseController::class, 'catalog'])->name('courses.index');
    Route::get('/my-courses', [StudentCourseController::class, 'mine'])->name('courses.mine');
    Route::get('/courses/{course}', [StudentCourseController::class, 'show'])->name('courses.show');
    Route::post('/courses/{course}/enroll', [StudentCourseController::class, 'enroll'])->name('courses.enroll');
    Route::delete('/courses/{course}/enroll', [StudentCourseController::class, 'unenroll'])->name('courses.unenroll');
    Route::get('/courses/{course}/continue', [StudentCourseController::class, 'resume'])->name('courses.resume');
    Route::get('/courses/{course}/lessons/{lesson}', [StudentCourseController::class, 'lesson'])->name('courses.lesson');
    Route::get('/courses/{course}/quizzes/{quiz}', [StudentCourseController::class, 'quiz'])->name('courses.quiz');
    Route::post('/courses/{course}/lessons/{lesson}/complete', [StudentCourseController::class, 'complete'])->name('courses.lesson.complete');
    Route::delete('/courses/{course}/lessons/{lesson}/complete', [StudentCourseController::class, 'incomplete'])->name('courses.lesson.incomplete');
    Route::post('/courses/{course}/lessons/{lesson}/heartbeat', [StudentCourseController::class, 'heartbeat'])
        ->middleware('throttle:30,1')->name('courses.lesson.heartbeat');

    Route::get('/announcements', [AnnouncementController::class, 'forStudent'])->name('announcements');

    // My progress report
    Route::get('/progress', [StudentReportController::class, 'index'])->name('reports.index');
    Route::get('/progress/export', [StudentReportController::class, 'export'])->name('reports.export');

    // Assignments
    Route::get('/assignments', [StudentAssignmentController::class, 'index'])->name('assignments.index');
    Route::post('/courses/{course}/lessons/{lesson}/assignment', [StudentAssignmentController::class, 'submit'])
        ->middleware('throttle:20,1')->name('assignments.submit');

    // Profile
    Route::get('/profile', [StudentProfileController::class, 'show'])->name('profile');
    Route::patch('/profile', [StudentProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [StudentProfileController::class, 'password'])->name('profile.password');

    // Certificates
    Route::get('/certificates', [StudentCertificateController::class, 'index'])->name('certificates.index');
    Route::get('/certificates/{certificate}', [StudentCertificateController::class, 'show'])->name('certificates.show');
    Route::get('/certificates/{certificate}/download', [StudentCertificateController::class, 'download'])->name('certificates.download');
});

// Public certificate verification (no login needed)
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/certificates/verify', [CertificateVerificationController::class, 'form'])->name('certificates.verify.form');
    Route::get('/certificates/verify/{code}', [CertificateVerificationController::class, 'show'])->name('certificates.verify');
});

// Quiz Taking & Grading (any authenticated user within the quiz's organization)
Route::middleware(['auth', 'verified'])->group(function () {
    Route::get('/quizzes/{quizId}/take', TakeQuiz::class)->name('quizzes.take');
    Route::get('/quiz-attempts/{attempt}/result', [QuizController::class, 'result'])->name('quizzes.result');
    Route::get('/my/quiz-attempts', [QuizController::class, 'history'])->name('quizzes.history');
});

// Grading (org admins see the whole organization; teachers see their own courses)
Route::middleware(['auth', 'role:org_admin,teacher', 'permission:grading'])->prefix('admin/grading')->name('admin.grading.')->group(function () {
    // AI grading suggestions (Phase 13.5)
    Route::middleware('throttle:30,1')->controller(\App\Http\Controllers\OrgAdmin\AiGradingController::class)->group(function () {
        Route::post('/ai/responses/{response}', 'response')->name('ai.response');
        Route::post('/ai/attempts/{attempt}', 'attempt')->name('ai.attempt');
        Route::post('/ai/submissions/{submission}', 'submission')->name('ai.submission');
    });
    Route::get('/', [GradingController::class, 'index'])->name('index');
    Route::get('/{attempt}', [GradingController::class, 'show'])->name('show');
    Route::put('/{attempt}', [GradingController::class, 'update'])->name('update');
});

// Profile Routes (Breeze default)
Route::middleware('auth')->group(function () {
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile.edit');
    Route::patch('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::delete('/profile', [ProfileController::class, 'destroy'])->name('profile.destroy');
});

// Organization Admin Routes
Route::middleware(['auth', 'role:org_admin'])->prefix('admin')->name('admin.')->group(function () {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');

    // Payments (Phase 13.3)
    Route::prefix('payments')->name('payments.')->controller(\App\Http\Controllers\OrgAdmin\PaymentController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/export', 'export')->name('export');
        Route::post('/{payment}/refund', 'refund')->name('refund');
        Route::get('/invoices/{invoice}', 'invoice')->name('invoice');
        Route::get('/settings', 'settings')->name('settings');
        Route::put('/settings', 'updateSettings')->name('settings.update');
        Route::post('/settings/test', 'testConnection')->name('settings.test');
        Route::get('/plans', 'plans')->name('plans');
        Route::post('/plans', 'storePlan')->name('plans.store');
        Route::put('/plans/{plan}', 'updatePlan')->name('plans.update');
        Route::delete('/plans/{plan}', 'destroyPlan')->name('plans.destroy');
    });

    // AI (Settings → AI, Phase 13.5)
    Route::get('/ai', [\App\Http\Controllers\OrgAdmin\AiController::class, 'settings'])->name('ai.settings');
    Route::put('/ai', [\App\Http\Controllers\OrgAdmin\AiController::class, 'update'])->name('ai.settings.update');
    Route::post('/ai/test', [\App\Http\Controllers\OrgAdmin\AiController::class, 'test'])->name('ai.settings.test');

    // Gamification (Settings → Gamification)
    Route::prefix('gamification')->name('gamification.')->controller(\App\Http\Controllers\OrgAdmin\GamificationController::class)->group(function () {
        Route::get('/', 'settings')->name('settings');
        Route::put('/', 'updateSettings')->name('settings.update');
        Route::get('/badges', 'badges')->name('badges');
        Route::get('/badges/new', 'createBadge')->name('badges.create');
        Route::post('/badges', 'storeBadge')->name('badges.store');
        Route::get('/badges/{badge}/edit', 'editBadge')->name('badges.edit');
        Route::put('/badges/{badge}', 'updateBadge')->name('badges.update');
        Route::delete('/badges/{badge}', 'destroyBadge')->name('badges.destroy');
        Route::post('/badges/{badge}/award', 'awardBadge')->name('badges.award');
        Route::delete('/badges/{badge}/holders/{user}', 'revokeBadge')->name('badges.revoke');
        Route::post('/points', 'adjustPoints')->name('points.adjust');
        Route::get('/rewards', 'rewards')->name('rewards');
        Route::post('/rewards', 'storeReward')->name('rewards.store');
        Route::put('/rewards/{reward}', 'updateReward')->name('rewards.update');
        Route::delete('/rewards/{reward}', 'destroyReward')->name('rewards.destroy');
        Route::get('/requests', 'redemptions')->name('redemptions');
        Route::post('/requests/{redemption}', 'handleRedemption')->name('redemptions.handle');
    });

    // Analytics & reports
    Route::get('/analytics/{tab?}', [AnalyticsController::class, 'index'])
        ->whereIn('tab', ['overview', 'users', 'courses', 'enrollments', 'revenue'])->name('analytics');
    Route::get('/analytics/{tab}/export', [AnalyticsController::class, 'export'])
        ->whereIn('tab', ['overview', 'users', 'courses', 'enrollments', 'revenue'])->name('analytics.export');

    // User bulk import (declare BEFORE the resource route so /users/import is not caught by /users/{user})
    Route::get('/users/import/template', [UserController::class, 'downloadTemplate'])->name('users.import.template');
    Route::post('/users/import', [UserController::class, 'import'])->name('users.import');
    Route::patch('/users/{user}/toggle-status', [UserController::class, 'toggleStatus'])->name('users.toggle-status');
    Route::post('/users/{user}/two-factor/reset', [UserController::class, 'resetTwoFactor'])->name('users.two-factor.reset');
    // Privacy / GDPR (Phase 14.1)
    Route::get('/users/{user}/personal-data', [\App\Http\Controllers\OrgAdmin\PrivacyController::class, 'exportUser'])->name('users.personal-data');
    Route::post('/users/{user}/erase', [\App\Http\Controllers\OrgAdmin\PrivacyController::class, 'eraseUser'])->name('users.erase');
    Route::get('/privacy-requests', [\App\Http\Controllers\OrgAdmin\PrivacyController::class, 'index'])->name('privacy.index');
    Route::post('/privacy-requests/{deletionRequest}/approve', [\App\Http\Controllers\OrgAdmin\PrivacyController::class, 'approve'])->name('privacy.approve');
    Route::post('/privacy-requests/{deletionRequest}/reject', [\App\Http\Controllers\OrgAdmin\PrivacyController::class, 'reject'])->name('privacy.reject');
    // Staff roles & permissions, security settings, activity log (Phase 14.1)
    Route::prefix('roles')->name('roles.')->controller(\App\Http\Controllers\OrgAdmin\StaffRoleController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('/', 'store')->name('store');
        Route::put('/{staffRole}', 'update')->name('update');
        Route::delete('/{staffRole}', 'destroy')->name('destroy');
    });
    Route::get('/security', [\App\Http\Controllers\OrgAdmin\SecurityController::class, 'edit'])->name('security.edit');
    Route::put('/security', [\App\Http\Controllers\OrgAdmin\SecurityController::class, 'update'])->name('security.update');
    Route::get('/activity', [\App\Http\Controllers\ActivityLogController::class, 'index'])->name('activity.index');
    Route::get('/activity/export', [\App\Http\Controllers\ActivityLogController::class, 'export'])->name('activity.export');

    Route::resource('users', UserController::class);
    Route::get('/settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::put('/settings', [SettingsController::class, 'update'])->name('settings.update');
    Route::post('/settings/test-email', [SettingsController::class, 'testEmail'])->name('settings.test-email');

    // Media & storage
    Route::get('/media', [MediaController::class, 'index'])->name('media.index');
    Route::post('/media/sync', [MediaController::class, 'sync'])->name('media.sync');
    Route::post('/media/cleanup', [MediaController::class, 'cleanup'])->name('media.cleanup');

});

/*
| Course management shared by org admins and teachers.
| Admins manage every course of their organization; teachers only the courses they teach
| (checked with Course::isManageableBy on every page and Livewire action).
*/
Route::middleware(['auth', 'role:org_admin,teacher'])->prefix('admin')->name('admin.')->group(function () {
    // Live classes (Phase 13.2)
    Route::prefix('live-classes')->name('live-classes.')->middleware('permission:live_classes.manage')->controller(\App\Http\Controllers\OrgAdmin\LiveClassController::class)->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('/new', 'create')->name('create');
        Route::post('/', 'store')->name('store');
        Route::get('/{liveClass}', 'show')->name('show');
        Route::get('/{liveClass}/edit', 'edit')->name('edit');
        Route::put('/{liveClass}', 'update')->name('update');
        Route::delete('/{liveClass}', 'destroy')->name('destroy');
        Route::post('/{liveClass}/cancel', 'cancel')->name('cancel');
        Route::put('/{liveClass}/attendance', 'updateAttendance')->name('attendance.update');
        Route::post('/{liveClass}/attendance/absent', 'markRestAbsent')->name('attendance.absent');
        Route::get('/{liveClass}/attendance.csv', 'exportAttendance')->name('attendance.export');
        Route::post('/{liveClass}/recording', 'storeRecording')->name('recording.store');
        Route::delete('/{liveClass}/recording', 'destroyRecording')->name('recording.destroy');
    });

    Route::get('/courses', fn () => view('orgadmin.courses.index'))->name('courses.index');
    Route::get('/courses/create', fn () => view('orgadmin.courses.create'))->middleware('permission:courses.create')->name('courses.create');

    Route::get('/courses/{course}/edit', function (Course $course) {
        abort_unless($course->isManageableBy(auth()->user()), 403, 'Unauthorized action.');
        return view('orgadmin.courses.edit', ['course' => $course]);
    })->name('courses.edit');

    Route::get('/courses/{course}/content', function (Course $course) {
        abort_unless($course->isManageableBy(auth()->user()), 403, 'Unauthorized action.');
        return view('orgadmin.courses.content', ['course' => $course]);
    })->name('courses.content');

    Route::post('/courses/{course}/duplicate', [CourseController::class, 'duplicate'])->middleware('permission:courses.create')->name('courses.duplicate');
    // Enrolling / removing students: admins, and teachers whose role allows it (their own courses)
    Route::middleware('permission:students.enroll')->group(function () {
        Route::post('/courses/{course}/students', [CourseController::class, 'enroll'])->name('courses.enroll');
        Route::patch('/courses/{course}/enrollments/{enrollment}', [CourseController::class, 'updateEnrollment'])->name('courses.enrollments.update');
        Route::delete('/courses/{course}/enrollments/{enrollment}', [CourseController::class, 'unenroll'])->name('courses.enrollments.destroy');
    });
    Route::get('/courses/{course}/students', [CourseController::class, 'students'])->name('courses.students');
    Route::get('/courses/{course}/students/{user}', [CourseController::class, 'studentProgress'])->name('courses.students.show');
    Route::get('/lessons/{lesson}/preview', [CourseController::class, 'previewLesson'])->name('lessons.preview');

    Route::get('/lessons/{lesson}/quiz', function (Lesson $lesson) {
        abort_unless($lesson->chapter->course->isManageableBy(auth()->user()), 403, 'Unauthorized action.');
        return view('orgadmin.lessons.quiz', ['lesson' => $lesson]);
    })->name('lessons.quiz');

    // Quizzes: course-level quiz builder + question import template
    Route::get('/quizzes/import-template', function () {
        return response(QuestionImporter::templateCsv(), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="questions_import_template.csv"',
        ]);
    })->name('quizzes.import-template');

    Route::get('/quizzes/{quiz}/edit', function (Quiz $quiz) {
        $quiz->load(['course', 'lesson.chapter.course']);
        abort_unless($quiz->resolveCourse()?->isManageableBy(auth()->user()), 403, 'Unauthorized action.');
        // Lesson quizzes keep using the lesson quiz page.
        if ($quiz->lesson_id) {
            return redirect()->route('admin.lessons.quiz', $quiz->lesson_id);
        }
        return view('orgadmin.quizzes.edit', ['quiz' => $quiz]);
    })->name('quizzes.edit');

    // Course reports (teachers: own courses; admins: all)
    Route::get('/reports', [ReportController::class, 'index'])->middleware('permission:reports.view')->name('reports.index');
    Route::get('/reports/courses/{course}', [ReportController::class, 'course'])->middleware('permission:reports.view')->name('reports.course');
    Route::get('/reports/courses/{course}/students', [ReportController::class, 'students'])->middleware('permission:reports.view')->name('reports.students');
    Route::get('/reports/courses/{course}/export/{type}', [ReportController::class, 'export'])
        ->whereIn('type', ['lessons', 'students'])->middleware('permission:reports.view')->name('reports.export');
    Route::get('/reports/students/{user}', [ReportController::class, 'student'])->middleware('permission:reports.view')->name('reports.student');
    Route::get('/reports/students/{user}/export', [ReportController::class, 'studentExport'])->middleware('permission:reports.view')->name('reports.student.export');

    // Assignments: settings (per assignment lesson) and grading
    Route::get('/lessons/{lesson}/assignment', [AssignmentController::class, 'edit'])->name('lessons.assignment');
    Route::put('/lessons/{lesson}/assignment', [AssignmentController::class, 'update'])->name('lessons.assignment.update');
    Route::delete('/lessons/{lesson}/assignment/resource', [AssignmentController::class, 'destroyResource'])->name('lessons.assignment.resource.destroy');
    Route::get('/assignments', [AssignmentController::class, 'index'])->middleware('permission:grading')->name('assignments.index');
    Route::get('/assignments/submissions/{submission}', [AssignmentController::class, 'show'])->middleware('permission:grading')->name('assignments.submissions.show');
    Route::put('/assignments/submissions/{submission}', [AssignmentController::class, 'grade'])->middleware('permission:grading')->name('assignments.submissions.grade');

    // Announcements (staff: write and manage)
    Route::middleware('permission:announcements.send')->group(function () {
        Route::get('/announcements', [AnnouncementController::class, 'index'])->name('announcements.index');
        Route::get('/announcements/create', [AnnouncementController::class, 'create'])->name('announcements.create');
        Route::post('/announcements', [AnnouncementController::class, 'store'])->name('announcements.store');
        Route::get('/announcements/{announcement}', [AnnouncementController::class, 'show'])->name('announcements.show');
        Route::get('/announcements/{announcement}/edit', [AnnouncementController::class, 'edit'])->name('announcements.edit');
        Route::put('/announcements/{announcement}', [AnnouncementController::class, 'update'])->name('announcements.update');
        Route::post('/announcements/{announcement}/expire', [AnnouncementController::class, 'expire'])->name('announcements.expire');
        Route::delete('/announcements/{announcement}', [AnnouncementController::class, 'destroy'])->name('announcements.destroy');
    });
});

// Language & timezone chosen by the user (profile pages, every role)
Route::put('/preferences/regional', [\App\Http\Controllers\RegionalPreferenceController::class, 'update'])
    ->middleware('auth')->name('preferences.regional.update');

// Notifications: bell, list and settings (every role)
Route::middleware(['auth', 'role:org_admin,teacher,student'])->prefix('notifications')->name('notifications.')->group(function () {
    Route::get('/', [NotificationController::class, 'index'])->name('index');
    Route::get('/count', [NotificationController::class, 'count'])->name('count');
    Route::get('/settings', [NotificationController::class, 'preferences'])->name('preferences');
    Route::put('/settings', [NotificationController::class, 'updatePreferences'])->name('preferences.update');
    Route::post('/read-all', [NotificationController::class, 'markAllRead'])->name('read-all');
    Route::delete('/read', [NotificationController::class, 'destroyRead'])->name('clear-read');
    Route::get('/{id}', [NotificationController::class, 'open'])->name('open');
});

// Paying (student's own payments)
Route::middleware(['auth', 'role:student'])->prefix('payments/{payment}')->name('payments.')
    ->controller(\App\Http\Controllers\Student\CheckoutController::class)->group(function () {
        Route::get('/checkout', 'checkout')->name('checkout');
        Route::post('/razorpay', 'razorpay')->name('razorpay');
        Route::get('/return', 'return')->name('return');
        Route::get('/cancel', 'cancel')->name('cancel');
        Route::get('/done', 'done')->name('done');
        Route::get('/status', 'status')->name('status');
    });

// Payment provider webhooks (no login; checked by signature). One URL per organization.
Route::post('/webhooks/payments/{gateway}/{organization}', [\App\Http\Controllers\PaymentWebhookController::class, 'handle'])
    ->whereIn('gateway', ['razorpay', 'stripe'])->middleware('throttle:120,1')->name('payments.webhook');

// "Add to calendar" file for a live class (students of the course and its staff)
Route::get('/live-classes/{liveClass}/calendar.ics', [\App\Http\Controllers\Student\LiveClassController::class, 'calendar'])
    ->middleware(['auth', 'role:org_admin,teacher,student'])->name('live-classes.calendar');

// Leaderboard (every role; students only when the organization shows it)
Route::get('/leaderboard', [\App\Http\Controllers\LeaderboardController::class, 'index'])
    ->middleware(['auth', 'role:org_admin,teacher,student'])->name('leaderboard');

// Course discussion forums (every role; access checked in ForumAccess)
Route::middleware(['auth', 'role:org_admin,teacher,student'])->prefix('forum')->name('forum.')->group(function () {
    Route::get('/', [ForumController::class, 'overview'])->name('overview');
    Route::get('/courses/{course}', [ForumController::class, 'index'])->name('index');
    Route::get('/courses/{course}/new', [ForumController::class, 'create'])->name('create');
    Route::post('/courses/{course}', [ForumController::class, 'store'])->middleware('throttle:10,1')->name('store');
    Route::post('/courses/{course}/toggle', [ForumController::class, 'toggle'])->name('toggle');
    Route::get('/topics/{topic}', [ForumController::class, 'show'])->name('show');
    Route::get('/topics/{topic}/edit', [ForumController::class, 'edit'])->name('edit');
    Route::put('/topics/{topic}', [ForumController::class, 'update'])->name('update');
    Route::delete('/topics/{topic}', [ForumController::class, 'destroy'])->name('destroy');
    Route::post('/topics/{topic}/replies', [ForumController::class, 'reply'])->middleware('throttle:20,1')->name('reply');
    Route::post('/topics/{topic}/answer', [ForumController::class, 'answer'])->name('answer');
    Route::post('/topics/{topic}/moderate', [ForumController::class, 'moderateTopic'])->name('moderate');
    Route::put('/replies/{post}', [ForumController::class, 'updatePost'])->name('posts.update');
    Route::delete('/replies/{post}', [ForumController::class, 'destroyPost'])->name('posts.destroy');
    Route::post('/replies/{post}/moderate', [ForumController::class, 'moderatePost'])->name('posts.moderate');
});

// Announcements addressed to me (every role)
Route::middleware(['auth', 'role:org_admin,teacher,student'])->group(function () {
    Route::get('/announcements', [AnnouncementController::class, 'inbox'])->name('announcements.inbox');
});

// Assignment files (private; access checked in the controller)
Route::middleware(['auth', 'role:org_admin,teacher,student'])->group(function () {
    Route::get('/assignments/{assignment}/resource', [AssignmentFileController::class, 'resource'])->name('assignments.resource');
    Route::get('/assignment-submissions/{submission}/files/{index}', [AssignmentFileController::class, 'submission'])
        ->whereNumber('index')->name('assignments.submissions.file');
});

// Messages: org admins, teachers and students
Route::middleware(['auth', 'role:org_admin,teacher,student'])->prefix('messages')->name('messages.')->group(function () {
    Route::get('/', [MessageController::class, 'index'])->name('index');
    Route::get('/new', [MessageController::class, 'create'])->name('create');
    Route::post('/', [MessageController::class, 'store'])->name('store');
    Route::get('/{conversation}', [MessageController::class, 'show'])->name('show');
    Route::post('/{conversation}', [MessageController::class, 'reply'])->name('reply');
});

require __DIR__ . '/auth.php';
