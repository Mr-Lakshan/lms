<?php

namespace App\Notifications;

use App\Models\User;

/**
 * Every kind of notification the LMS sends, who can get it, and the default
 * in-app / email setting. Users change these on Notification settings.
 */
class NotificationTypes
{
    public const STAFF = ['org_admin', 'teacher'];
    public const ALL = ['org_admin', 'teacher', 'student'];

    /** key => [label, description, roles, default in-app, default email] */
    public const TYPES = [
        'new_message' => ['New messages', 'Someone sends you a private message.', self::ALL, true, true],
        'announcement' => ['Announcements', 'A new announcement is posted for you. Email is only sent when the author chooses to email it.', self::ALL, true, true],
        'enrolled' => ['Added to a course', 'An admin enrolls you in a course.', ['student'], true, true],
        'assignment_due' => ['Assignment reminders', 'An assignment is due within 24 hours and you haven\'t handed it in.', ['student'], true, true],
        'assignment_graded' => ['Assignment results', 'Your assignment is graded or returned for changes.', ['student'], true, true],
        'quiz_graded' => ['Quiz results', 'A teacher finishes grading your quiz.', ['student'], true, true],
        'certificate' => ['Certificates', 'You complete a course and earn a certificate.', ['student'], true, true],
        'assignment_submitted' => ['Assignment submissions', 'A student hands in an assignment in your course.', self::STAFF, true, false],
        'quiz_needs_grading' => ['Quizzes to grade', 'A student submits a quiz with answers you need to grade.', self::STAFF, true, false],
        'forum_topic' => ['New discussion topics', 'A student starts a new topic in your course discussion.', self::STAFF, true, false],
        'forum_reply' => ['Discussion replies', 'Someone replies to a topic you started or joined.', self::ALL, true, false],
        'live_class' => ['Live classes', 'A live class is scheduled, changed, cancelled or its recording is added.', ['student'], true, true],
        'live_class_reminder' => ['Live class reminders', 'A live class starts within the hour.', ['student'], true, true],
        'payment' => ['Payment receipts', 'A payment goes through, with its invoice.', ['student'], true, true],
        'subscription' => ['Plan reminders', 'Your plan is about to end.', ['student'], true, true],
        'privacy' => ['Privacy requests', 'Account deletion requests and their outcome.', ['org_admin', 'teacher', 'student'], true, true],
        'sale' => ['New sales', 'A student pays for a course or plan.', ['org_admin'], true, false],
        'badge_earned' => ['Badges earned', 'You earn a new badge.', ['student'], true, false],
        'level_up' => ['Level ups', 'You reach a new level.', ['student'], true, false],
        'reward_update' => ['Reward requests', 'A reward you asked for is approved or declined.', ['student'], true, true],
        'reward_request' => ['Reward requests to review', 'A student asks to redeem a reward.', ['org_admin'], true, false],
    ];

    public static function forRole(string $role): array
    {
        return array_filter(self::TYPES, fn ($t) => in_array($role, $t[2], true));
    }

    public static function wants(User $user, string $type, string $channel): bool
    {
        $definition = self::TYPES[$type] ?? null;
        if (! $definition || ! in_array($user->role, $definition[2], true)) {
            return false;
        }

        $default = $channel === 'mail' ? $definition[4] : $definition[3];
        $prefs = $user->notification_preferences ?? [];

        return (bool) ($prefs[$type][$channel] ?? $default);
    }
}
