<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Security\TwoFactor;
use App\Support\ActivityLog;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Settings → Security: two-factor sign-in policy (Phase 14.1). */
class SecurityController extends Controller
{
    public function edit()
    {
        $org = auth()->user()->organization;
        $stats = User::where('organization_id', $org->id)
            ->selectRaw('role, COUNT(*) as total, SUM(CASE WHEN two_factor_confirmed_at IS NOT NULL THEN 1 ELSE 0 END) as with_2fa')
            ->groupBy('role')->get()->keyBy('role');

        return view('orgadmin.security.edit', ['organization' => $org, 'stats' => $stats]);
    }

    public function update(Request $request)
    {
        $org = auth()->user()->organization;
        $data = $request->validate(['two_factor_policy' => ['required', Rule::in(array_keys(TwoFactor::POLICIES))]]);

        // An admin making it compulsory must have it on themselves, or they would lock their own session out.
        $me = auth()->user();
        if ($data['two_factor_policy'] !== 'off' && ! app(TwoFactor::class)->enabled($me)) {
            return back()->withErrors(['two_factor_policy' => 'Turn on two-factor sign-in for your own account first (Profile → Two-factor sign-in).'])->withInput();
        }

        $old = $org->two_factor_policy ?? 'off';
        $org->forceFill(['two_factor_policy' => $data['two_factor_policy']])->save();
        if ($old !== $data['two_factor_policy']) {
            ActivityLog::record('settings.updated', $org, 'Two-factor policy: ' . TwoFactor::POLICIES[$data['two_factor_policy']], ['two_factor_policy' => [$old, $data['two_factor_policy']]]);
        }

        return redirect()->route('admin.security.edit')->with('success', 'Security settings saved.');
    }
}
