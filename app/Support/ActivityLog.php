<?php

namespace App\Support;

use App\Models\ActivityLog as Log;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Activity log: who did what, when and from where. Never stores passwords, keys or other
 * secrets, only which settings changed. A failed log write never breaks the action.
 */
class ActivityLog
{
    public const GROUPS = [
        'auth' => 'Sign-in',
        'security' => 'Security',
        'users' => 'Users & roles',
        'courses' => 'Courses & enrollments',
        'grading' => 'Grading',
        'payments' => 'Payments',
        'settings' => 'Settings',
    ];

    /** action => [group, label] */
    public const ACTIONS = [
        'auth.login' => ['auth', 'Signed in'],
        'auth.login_failed' => ['auth', 'Failed sign-in'],
        'auth.lockout' => ['auth', 'Sign-in blocked (too many tries)'],
        'auth.logout' => ['auth', 'Signed out'],
        'auth.password_changed' => ['security', 'Changed password'],
        'auth.password_reset' => ['security', 'Reset password by email'],
        'security.2fa_enabled' => ['security', 'Turned on two-factor'],
        'security.2fa_disabled' => ['security', 'Turned off two-factor'],
        'security.2fa_reset' => ['security', 'Reset two-factor for a user'],
        'security.2fa_failed' => ['security', 'Wrong two-factor code'],
        'security.recovery_code_used' => ['security', 'Used a recovery code'],
        'user.created' => ['users', 'Created user'],
        'user.updated' => ['users', 'Changed user'],
        'user.deleted' => ['users', 'Deleted user'],
        'user.imported' => ['users', 'Imported users'],
        'user.erased' => ['users', 'Deleted personal data'],
        'privacy.export' => ['users', 'Downloaded personal data'],
        'privacy.request' => ['users', 'Asked to delete account'],
        'privacy.rejected' => ['users', 'Declined account deletion'],
        'backup.created' => ['security', 'Backup made'],
        'backup.failed' => ['security', 'Backup failed'],
        'backup.downloaded' => ['security', 'Downloaded a backup'],
        'backup.deleted' => ['security', 'Deleted a backup'],
        'role.created' => ['users', 'Created staff role'],
        'role.updated' => ['users', 'Changed staff role'],
        'role.deleted' => ['users', 'Deleted staff role'],
        'course.created' => ['courses', 'Created course'],
        'course.status' => ['courses', 'Changed course status'],
        'course.deleted' => ['courses', 'Deleted course'],
        'enrollment.added' => ['courses', 'Enrolled a student'],
        'enrollment.changed' => ['courses', 'Changed an enrollment'],
        'enrollment.removed' => ['courses', 'Removed a student'],
        'grading.quiz' => ['grading', 'Graded quiz answers'],
        'grading.assignment' => ['grading', 'Graded an assignment'],
        'payment.refunded' => ['payments', 'Refunded a payment'],
        'settings.updated' => ['settings', 'Changed settings'],
    ];

    /** Keys whose values are never written to the log. */
    private const SECRET = '/password|secret|key|token/i';

    public static function record(string $action, ?Model $subject = null, string $description = '', array $properties = [], ?User $user = null, ?int $organizationId = null): void
    {
        try {
            $user ??= auth()->user();
            $request = app()->runningInConsole() && ! app()->runningUnitTests() ? null : request();

            Log::create([
                'organization_id' => $organizationId ?? $user?->organization_id ?? ($subject?->organization_id ?? null),
                'user_id' => $user?->id,
                'action' => Str::limit($action, 50, ''),
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey(),
                'description' => Str::limit($description ?: (self::ACTIONS[$action][1] ?? $action), 250),
                'properties' => $properties ? self::clean($properties) : null,
                'ip' => $request?->ip(),
                'user_agent' => $request ? Str::limit((string) $request->userAgent(), 250, '') : null,
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    /** Names of the settings that changed between two arrays (values of secrets left out). */
    public static function changedKeys(array $before, array $after): array
    {
        $keys = [];
        foreach (array_unique(array_merge(array_keys($before), array_keys($after))) as $key) {
            if (($before[$key] ?? null) != ($after[$key] ?? null)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    private static function clean(array $properties): array
    {
        foreach ($properties as $key => $value) {
            if (is_string($key) && preg_match(self::SECRET, $key)) {
                $properties[$key] = '(hidden)';
            } elseif (is_array($value)) {
                $properties[$key] = self::clean($value);
            } elseif (is_string($value)) {
                $properties[$key] = Str::limit($value, 200);
            }
        }

        return $properties;
    }
}
