<?php

namespace App\Support;

use App\Models\Organization;
use App\Models\StaffRole;
use App\Models\User;

/**
 * What teachers may do. Org admins and the super admin can always do everything.
 * A teacher's permissions come from their staff role; teachers without one use the
 * organization's built-in "Teacher" role (created on first use with the defaults below,
 * which match how teachers worked before roles existed).
 */
class StaffPermissions
{
    /** key => [label, description, on for the default Teacher role] */
    public const PERMISSIONS = [
        'courses.create' => ['Create courses', 'Create new courses and copy existing ones.', true],
        'courses.publish' => ['Publish courses', 'Publish, unpublish and archive courses. Without it, new courses stay drafts.', true],
        'courses.delete' => ['Delete courses', 'Delete courses they manage.', false],
        'courses.manage_all' => ['Manage all courses', 'Work on every course of the organization, not only the ones they teach (content, students, grading, reports, live classes, discussions).', false],
        'students.enroll' => ['Enroll students', 'Add students to their courses and remove them.', false],
        'grading' => ['Grade work', 'Grade quiz answers and assignments.', true],
        'reports.view' => ['View reports', 'See course and student reports and export them.', true],
        'announcements.send' => ['Send announcements', 'Write announcements to their students.', true],
        'live_classes.manage' => ['Live classes', 'Schedule live classes, take attendance and add recordings.', true],
        'forum.moderate' => ['Moderate discussions', 'Pin, lock, hide and delete posts in course discussions.', true],
    ];

    public static function defaults(): array
    {
        return array_keys(array_filter(self::PERMISSIONS, fn ($p) => $p[2]));
    }

    /** The organization's built-in Teacher role (created when first needed). */
    public static function defaultRole(Organization $org): StaffRole
    {
        return StaffRole::firstOrCreate(
            ['organization_id' => $org->id, 'is_default' => true],
            ['name' => 'Teacher', 'description' => 'Teachers without another role.', 'permissions' => self::defaults()],
        );
    }

    public static function allows(?User $user, string $permission): bool
    {
        if (! $user || ! isset(self::PERMISSIONS[$permission])) {
            return false;
        }
        if ($user->role === 'super_admin' || $user->role === 'org_admin') {
            return true;
        }
        if ($user->role !== 'teacher') {
            return false;
        }

        return in_array($permission, self::forTeacher($user), true);
    }

    /** @return array<int, string> */
    public static function forTeacher(User $user): array
    {
        return $user->permissionMemo ??= self::resolve($user);
    }

    private static function resolve(User $user): array
    {
        $role = $user->staff_role_id ? $user->staffRole : null;
        if ($role && $role->organization_id === $user->organization_id) {
            return (array) $role->permissions;
        }

        $default = $user->organization_id
            ? StaffRole::where('organization_id', $user->organization_id)->where('is_default', true)->value('permissions')
            : null;

        return $default !== null ? (array) (is_string($default) ? json_decode($default, true) : $default) : self::defaults();
    }
}
