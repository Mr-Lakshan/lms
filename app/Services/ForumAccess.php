<?php

namespace App\Services;

use App\Models\Course;
use App\Models\Enrollment;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\User;

/**
 * Who can read, post in and moderate a course discussion.
 *  - Moderators: course staff (the course teacher, org admins).
 *  - Members: students with an active or completed enrollment.
 *  - When the forum is turned off only moderators can open it (to turn it back on).
 */
class ForumAccess
{
    public static function canModerate(?User $user, Course $course): bool
    {
        return $user !== null && $course->isManageableBy($user) && $user->hasPermission('forum.moderate');
    }

    public static function isMember(User $user, Course $course): bool
    {
        return $user->role === 'student'
            && $user->organization_id === $course->organization_id
            && Enrollment::where('user_id', $user->id)->where('course_id', $course->id)->whereIn('status', ['active', 'completed'])->exists();
    }

    public static function canView(User $user, Course $course): bool
    {
        if (self::canModerate($user, $course)) {
            return true;
        }

        return $course->forum_enabled && $course->status !== 'draft' && self::isMember($user, $course);
    }

    public static function canPostIn(User $user, ForumTopic $topic): bool
    {
        $course = $topic->course;
        if (self::canModerate($user, $course)) {
            return true;
        }

        return self::canView($user, $course) && ! $topic->is_locked && ! $topic->is_hidden;
    }

    public static function canEditPost(User $user, ForumPost $post): bool
    {
        $topic = $post->topic;

        return self::canModerate($user, $topic->course)
            || ($post->user_id === $user->id && ! $post->is_hidden && self::canPostIn($user, $topic));
    }

    public static function canEditTopic(User $user, ForumTopic $topic): bool
    {
        return self::canModerate($user, $topic->course)
            || ($topic->user_id === $user->id && ! $topic->is_hidden && ! $topic->is_locked && self::canView($user, $topic->course));
    }

    /** Authors can delete their topic while nobody has replied; moderators always. */
    public static function canDeleteTopic(User $user, ForumTopic $topic): bool
    {
        return self::canModerate($user, $topic->course)
            || ($topic->user_id === $user->id && $topic->posts()->count() === 0 && self::canView($user, $topic->course));
    }

    public static function canMarkAnswer(User $user, ForumTopic $topic): bool
    {
        return self::canModerate($user, $topic->course)
            || ($topic->user_id === $user->id && ! $topic->is_locked && self::canView($user, $topic->course));
    }
}
