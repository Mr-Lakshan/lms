<?php

namespace App\Services;

use App\Models\User;
use App\Support\ActivityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * GDPR tools (Phase 14.1): a copy of everything stored about a person, and erasing their
 * personal data while keeping anonymous academic and payment records.
 */
class PrivacyService
{
    /** table => [title, column that points to the user] — what belongs in a person's data export. */
    private const EXPORT = [
        'enrollments' => ['Courses', 'user_id'],
        'lesson_progress' => ['Lesson progress', 'user_id'],
        'quiz_attempts' => ['Quiz attempts', 'user_id'],
        'assignment_submissions' => ['Assignment submissions', 'user_id'],
        'certificates' => ['Certificates', 'user_id'],
        'live_class_attendances' => ['Live class attendance', 'user_id'],
        'forum_topics' => ['Discussion topics', 'user_id'],
        'forum_posts' => ['Discussion posts', 'user_id'],
        'messages' => ['Messages you sent', 'user_id'],
        'point_transactions' => ['Points', 'user_id'],
        'user_badges' => ['Badges', 'user_id'],
        'reward_redemptions' => ['Rewards', 'user_id'],
        'subscriptions' => ['Plans', 'user_id'],
        'payments' => ['Payments', 'user_id'],
        'invoices' => ['Invoices', 'user_id'],
        'ai_chat_messages' => ['Study assistant chats', 'user_id'],
        'activity_logs' => ['Sign-ins and account activity', 'user_id'],
        'deletion_requests' => ['Account deletion requests', 'user_id'],
    ];

    /** Never part of an export. */
    private const HIDDEN = '/password|remember_token|secret|recovery_codes|token/i';

    public function export(User $user): array
    {
        $profile = collect($user->makeVisible([])->toArray())
            ->reject(fn ($v, $k) => preg_match(self::HIDDEN, (string) $k))
            ->merge(['phone' => $user->phone, 'organization' => $user->organization?->name, 'two_factor_sign_in' => $user->two_factor_confirmed_at !== null])
            ->all();

        $courses = DB::table('courses')->pluck('title', 'id');
        $data = [
            'exported_at' => now()->toIso8601String(),
            'about' => 'All personal data ' . ($user->organization?->name ?? config('app.name')) . ' stores about you on this learning platform.',
            'profile' => $profile,
        ];

        foreach (self::EXPORT as $table => [$title, $column]) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $rows = DB::table($table)->where($column, $user->id)->orderBy('id')->get()->map(function ($row) use ($courses) {
                $row = collect((array) $row)->reject(fn ($v, $k) => preg_match(self::HIDDEN, (string) $k));
                if ($row->has('course_id') && $row['course_id']) {
                    $row['course_title'] = $courses[$row['course_id']] ?? null;
                }

                return $row->map(fn ($v) => is_string($v) && Str::startsWith($v, ['{', '[']) && json_validate($v) ? json_decode($v, true) : $v)->all();
            });
            if ($rows->isNotEmpty()) {
                $data[Str::snake(str_replace(' ', '_', $title))] = $rows->all();
            }
        }

        // Answers to quiz questions
        $attemptIds = DB::table('quiz_attempts')->where('user_id', $user->id)->pluck('id');
        if ($attemptIds->isNotEmpty()) {
            $data['quiz_answers'] = DB::table('question_responses')->whereIn('quiz_attempt_id', $attemptIds)
                ->join('questions', 'questions.id', '=', 'question_responses.question_id')
                ->select('question_responses.quiz_attempt_id', 'questions.question_text', 'question_responses.answer', 'question_responses.is_correct',
                    'question_responses.points_earned', 'question_responses.feedback', 'question_responses.created_at')
                ->orderBy('question_responses.id')->get()->map(fn ($r) => (array) $r)->all();
        }

        $data['notifications'] = DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $user->id)
            ->orderBy('created_at')->get(['data', 'read_at', 'created_at'])
            ->map(fn ($n) => ['notification' => json_decode($n->data, true), 'read_at' => $n->read_at, 'created_at' => $n->created_at])->all();

        return $data;
    }

    /**
     * Remove a person's personal data. Their account stays as "Deleted user #id" (signed out,
     * can't sign in) so grades, attendance and payments remain correct, anonymously.
     */
    public function erase(User $user, ?User $by = null): void
    {
        $id = $user->id;

        DB::transaction(function () use ($user, $id) {
            if ($user->avatar && ! Str::startsWith($user->avatar, ['http://', 'https://'])) {
                Storage::disk('public')->delete($user->avatar);
            }

            // Files they handed in (the marks stay).
            DB::table('assignment_submissions')->where('user_id', $id)->get(['id', 'files'])->each(function ($s) {
                foreach ((array) json_decode((string) $s->files, true) as $file) {
                    if (! empty($file['path'])) {
                        Storage::disk(\App\Models\Assignment::DISK)->delete($file['path']); // private disk
                    }
                }
            });
            DB::table('assignment_submissions')->where('user_id', $id)->update(['text_answer' => null, 'link_url' => null, 'files' => null, 'ai_review' => null]);

            // Things they wrote for others to read.
            DB::table('messages')->where('user_id', $id)->update(['body' => '[deleted]']);
            DB::table('forum_posts')->where('user_id', $id)->update(['body' => '[deleted]']);
            DB::table('forum_topics')->where('user_id', $id)->update(['body' => '[deleted]']);

            // Private data with no record value.
            DB::table('ai_chat_messages')->where('user_id', $id)->delete();
            DB::table('notifications')->where('notifiable_type', User::class)->where('notifiable_id', $id)->delete();
            DB::table('sessions')->where('user_id', $id)->delete();

            // Records kept for the school, without the name.
            DB::table('certificates')->where('user_id', $id)->update(['student_name' => 'Deleted user', 'revoked_at' => now()]);
            DB::table('invoices')->where('user_id', $id)->get(['id', 'data'])->each(function ($invoice) {
                $data = json_decode((string) $invoice->data, true) ?: [];
                $data['buyer'] = ['name' => 'Deleted user', 'email' => null];
                DB::table('invoices')->where('id', $invoice->id)->update(['data' => json_encode($data)]);
            });

            $user->forceFill([
                'name' => "Deleted user #{$id}",
                'email' => "deleted-{$id}@deleted.invalid",
                'email_verified_at' => null,
                'phone' => null,
                'avatar' => null,
                'password' => Hash::make(Str::random(40)),
                'remember_token' => null,
                'is_active' => false,
                'notification_preferences' => null,
                'two_factor_secret' => null,
                'two_factor_recovery_codes' => null,
                'two_factor_confirmed_at' => null,
                'staff_role_id' => null,
            ])->save();
        });

        DB::table('deletion_requests')->where('user_id', $id)->where('status', 'pending')
            ->update(['status' => 'approved', 'decided_by' => $by?->id, 'decided_at' => now(), 'updated_at' => now()]);

        ActivityLog::record('user.erased', $user, "Deleted the personal data of user #{$id}", ['user_id' => $id], user: $by, organizationId: $user->organization_id);
    }
}
