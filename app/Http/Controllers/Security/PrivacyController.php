<?php

namespace App\Http\Controllers\Security;

use App\Http\Controllers\Controller;
use App\Models\DeletionRequest;
use App\Models\User;
use App\Notifications\DeletionRequestedNotification;
use App\Services\PrivacyService;
use App\Support\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

/** Profile → Your data & privacy (every role): download my data, ask to delete my account. */
class PrivacyController extends Controller
{
    public function show(Request $request)
    {
        $user = $request->user();

        return view('security.privacy', [
            'user' => $user,
            'pending' => DeletionRequest::where('user_id', $user->id)->pending()->latest('id')->first(),
            'lastRejected' => DeletionRequest::where('user_id', $user->id)->where('status', 'rejected')->latest('id')->first(),
            'canRequest' => in_array($user->role, ['teacher', 'student'], true) && $user->organization_id,
            'policyUrl' => self::policyUrl($user),
        ]);
    }

    public function export(Request $request, PrivacyService $privacy)
    {
        $user = $request->user();
        ActivityLog::record('privacy.export', $user, 'Downloaded a copy of their personal data');

        return response()->streamDownload(function () use ($privacy, $user) {
            echo json_encode($privacy->export($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        }, 'my-data-' . now()->format('Y-m-d') . '.json', ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    public function requestDeletion(Request $request)
    {
        $user = $request->user();
        abort_unless(in_array($user->role, ['teacher', 'student'], true) && $user->organization_id, 403);
        $data = $request->validate(['password' => ['required', 'string'], 'reason' => ['nullable', 'string', 'max:1000']]);
        if (! Hash::check($data['password'], $user->password)) {
            throw ValidationException::withMessages(['password' => __('The password is incorrect.')]);
        }
        if (DeletionRequest::where('user_id', $user->id)->pending()->exists()) {
            return back()->with('error', __('You already asked. Your school will review it.'));
        }

        $deletion = DeletionRequest::create(['organization_id' => $user->organization_id, 'user_id' => $user->id, 'reason' => $data['reason'] ?? null]);
        ActivityLog::record('privacy.request', $deletion, 'Asked for their account to be deleted');

        User::where('organization_id', $user->organization_id)->where('role', 'org_admin')->where('is_active', true)->get()
            ->each(fn ($admin) => $admin->notify(new DeletionRequestedNotification($deletion)));

        return redirect()->route('privacy.show')->with('success', __('Request sent. Your school will review it and let you know.'));
    }

    public function cancelRequest(Request $request)
    {
        DeletionRequest::where('user_id', $request->user()->id)->pending()->update(['status' => 'cancelled']);

        return redirect()->route('privacy.show')->with('success', __('Request cancelled. Your account stays as it is.'));
    }

    /** The organization's privacy policy, else the platform's (System Settings → General). */
    public static function policyUrl(?User $user = null): ?string
    {
        $org = $user?->organization ?? (app()->bound('domain.organization') ? app('domain.organization') : null);

        return $org?->privacy_policy_url ?: app(\App\Services\PlatformSettings::class)->get('privacy_policy_url');
    }
}
