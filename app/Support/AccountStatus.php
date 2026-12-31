<?php

namespace App\Support;

use App\Models\User;

/**
 * Phase 15 (found in UAT review): turned-off accounts and accounts of an organization that is
 * not active could still sign in. This says why a user may not use the LMS right now, or null.
 */
class AccountStatus
{
    public static function problem(?User $user): ?string
    {
        if (! $user) {
            return null;
        }
        // A just-created model may not have the column yet; the database default is "active".
        if ($user->is_active !== null && ! $user->is_active) {
            return __('This account has been turned off. Please contact your school.');
        }
        $status = $user->role !== 'super_admin' && $user->organization_id ? $user->organization?->status : null;
        if ($status !== null && $status !== 'active') {
            return __('Your organization\'s account is not active right now. Please contact your school.');
        }

        return null;
    }
}
