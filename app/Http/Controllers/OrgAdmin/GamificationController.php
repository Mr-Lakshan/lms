<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Models\Badge;
use App\Models\PointTransaction;
use App\Models\Reward;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\GamificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Settings → Gamification (org admins): point values, levels, badges, rewards and requests. */
class GamificationController extends Controller
{
    public function __construct(private GamificationService $game)
    {
    }

    private function org()
    {
        return auth()->user()->organization;
    }

    /* ---------------- Settings ---------------- */

    public function settings()
    {
        $org = $this->org();
        $this->game->ensureDefaultBadges($org);
        $settings = $this->game->settings($org);

        $stats = [
            'points' => (int) PointTransaction::where('organization_id', $org->id)->earning()->where('points', '>', 0)->sum('points'),
            'players' => (int) PointTransaction::where('organization_id', $org->id)->earning()->distinct()->count('user_id'),
            'badges' => (int) DB::table('user_badges')->join('badges', 'badges.id', '=', 'user_badges.badge_id')->where('badges.organization_id', $org->id)->count(),
            'pending' => RewardRedemption::where('organization_id', $org->id)->where('status', 'pending')->count(),
        ];

        return view('orgadmin.gamification.settings', [
            'settings' => $settings,
            'stats' => $stats,
            'labels' => PointTransaction::LABELS,
            'students' => User::where('organization_id', $org->id)->where('role', 'student')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email', 'points']),
        ]);
    }

    public function updateSettings(Request $request)
    {
        $pointKeys = array_keys(config('lms.gamification.points'));
        $rules = [
            'enabled' => ['boolean'],
            'show_leaderboard' => ['boolean'],
            'forum_daily_cap' => ['required', 'integer', 'min:0', 'max:1000'],
            'levels' => ['required', 'array', 'min:2', 'max:20'],
            'levels.*.min' => ['nullable', 'integer', 'min:0', 'max:10000000'],
            'levels.*.name' => ['nullable', 'string', 'max:40'],
        ];
        foreach ($pointKeys as $key) {
            $rules["points.$key"] = ['required', 'integer', 'min:0', 'max:10000'];
        }
        $data = $request->validate($rules, [], ['levels.*.name' => 'level name', 'levels.*.min' => 'level points']);

        // Keep filled rows, sorted; the first level always starts at 0.
        $levels = collect($data['levels'])
            ->filter(fn ($l) => isset($l['name']) && trim($l['name']) !== '' && isset($l['min']))
            ->map(fn ($l) => [(int) $l['min'], trim($l['name'])])
            ->unique(0)->sortBy(0)->values()->all();
        if (count($levels) < 2) {
            return back()->withErrors(['levels' => 'Add at least two levels, each with a name and points.'])->withInput();
        }
        $levels[0][0] = 0;

        $org = $this->org();
        $raw = $org->gamification ?? [];
        $org->forceFill(['gamification' => array_merge($raw, [
            'enabled' => $request->boolean('enabled'),
            'show_leaderboard' => $request->boolean('show_leaderboard'),
            'forum_daily_cap' => (int) $data['forum_daily_cap'],
            'points' => array_map('intval', $data['points']),
            'levels' => $levels,
        ])])->save();

        return redirect()->route('admin.gamification.settings')->with('success', 'Gamification settings saved.');
    }

    /** Give or take points (bonus or correction) for one student. */
    public function adjustPoints(Request $request)
    {
        $org = $this->org();
        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->where('organization_id', $org->id)->where('role', 'student')],
            'points' => ['required', 'integer', 'between:-10000,10000', 'not_in:0'],
            'reason' => ['required', 'string', 'max:200'],
        ], ['points.not_in' => 'Enter a positive number to give points or a negative one to take them away.']);

        $student = User::findOrFail($data['user_id']);
        if (! $this->game->participates($student)) {
            return back()->withErrors(['user_id' => 'Turn gamification on first.']);
        }
        $this->game->adjust($student, (int) $data['points'], $data['reason'], auth()->user());

        return back()->with('success', ($data['points'] > 0 ? 'Gave ' : 'Took ') . number_format(abs($data['points'])) . ' points ' . ($data['points'] > 0 ? 'to ' : 'from ') . $student->name . '.');
    }

    /* ---------------- Badges ---------------- */

    public function badges()
    {
        $org = $this->org();
        $this->game->ensureDefaultBadges($org);

        return view('orgadmin.gamification.badges', [
            'badges' => Badge::where('organization_id', $org->id)->withCount('users')->orderBy('sort')->orderBy('id')->get(),
            'students' => User::where('organization_id', $org->id)->where('role', 'student')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email']),
        ]);
    }

    public function createBadge()
    {
        return view('orgadmin.gamification.badge-form', ['badge' => new Badge(['icon' => '🏅', 'color' => 'amber', 'criteria' => 'manual', 'is_active' => true])]);
    }

    public function storeBadge(Request $request)
    {
        $data = $this->validateBadge($request);
        $org = $this->org();
        Badge::create($data + ['organization_id' => $org->id, 'sort' => (int) Badge::where('organization_id', $org->id)->max('sort') + 1]);

        // Students who already qualify get it straight away.
        $this->recheckAll();

        return redirect()->route('admin.gamification.badges')->with('success', 'Badge created.');
    }

    public function editBadge(Badge $badge)
    {
        $this->own($badge);

        return view('orgadmin.gamification.badge-form', [
            'badge' => $badge,
            'holders' => $badge->users()->orderByPivot('awarded_at', 'desc')->get(['users.id', 'users.name', 'users.email']),
        ]);
    }

    public function updateBadge(Request $request, Badge $badge)
    {
        $this->own($badge);
        $badge->update($this->validateBadge($request));
        $this->recheckAll();

        return redirect()->route('admin.gamification.badges')->with('success', 'Badge updated.');
    }

    public function destroyBadge(Badge $badge)
    {
        $this->own($badge);
        $badge->delete();

        return redirect()->route('admin.gamification.badges')->with('success', 'Badge deleted. Students who had it no longer show it.');
    }

    public function awardBadge(Request $request, Badge $badge)
    {
        $this->own($badge);
        $org = $this->org();
        $data = $request->validate([
            'user_id' => ['required', Rule::exists('users', 'id')->where('organization_id', $org->id)->where('role', 'student')],
            'note' => ['nullable', 'string', 'max:200'],
        ]);
        $student = User::findOrFail($data['user_id']);

        $given = $this->game->giveBadge($student, $badge, auth()->user(), $data['note'] ?? null);

        return back()->with($given ? 'success' : 'error', $given ? "Gave \"{$badge->name}\" to {$student->name}." : "{$student->name} already has this badge.");
    }

    public function revokeBadge(Badge $badge, User $user)
    {
        $this->own($badge);
        DB::table('user_badges')->where('badge_id', $badge->id)->where('user_id', $user->id)->delete();

        return back()->with('success', "Removed \"{$badge->name}\" from {$user->name}.");
    }

    private function validateBadge(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:80'],
            'description' => ['nullable', 'string', 'max:255'],
            'icon' => ['required', Rule::in(Badge::ICONS)],
            'color' => ['required', Rule::in(Badge::COLORS)],
            'criteria' => ['required', Rule::in(array_keys(Badge::CRITERIA))],
            'threshold' => ['nullable', 'required_unless:criteria,manual', 'integer', 'min:1', 'max:10000000'],
            'points_reward' => ['nullable', 'integer', 'min:0', 'max:10000'],
            'is_active' => ['boolean'],
        ], ['threshold.required_unless' => 'Enter how many are needed to earn this badge.']);

        $data['threshold'] = $data['criteria'] === 'manual' ? null : (int) $data['threshold'];
        $data['points_reward'] = (int) ($data['points_reward'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    /** After badge changes: give it to everyone who already qualifies. */
    private function recheckAll(): void
    {
        User::where('organization_id', $this->org()->id)->where('role', 'student')->where('is_active', true)
            ->where('points', '>', 0)->each(fn (User $u) => $this->game->evaluateBadges($u));
    }

    /* ---------------- Rewards ---------------- */

    public function rewards()
    {
        return view('orgadmin.gamification.rewards', [
            'rewards' => Reward::where('organization_id', $this->org()->id)
                ->withCount(['redemptions', 'redemptions as pending_count' => fn ($q) => $q->where('status', 'pending')])
                ->orderByDesc('is_active')->orderBy('cost')->get(),
        ]);
    }

    public function storeReward(Request $request)
    {
        Reward::create($this->validateReward($request) + ['organization_id' => $this->org()->id]);

        return redirect()->route('admin.gamification.rewards')->with('success', 'Reward added.');
    }

    public function updateReward(Request $request, Reward $reward)
    {
        abort_unless($reward->organization_id === $this->org()->id, 404);
        $reward->update($this->validateReward($request));

        return redirect()->route('admin.gamification.rewards')->with('success', 'Reward updated.');
    }

    public function destroyReward(Reward $reward)
    {
        abort_unless($reward->organization_id === $this->org()->id, 404);
        if ($reward->redemptions()->where('status', 'pending')->exists()) {
            return back()->with('error', 'Handle the waiting requests for this reward first, or switch it off instead.');
        }
        $reward->delete();

        return redirect()->route('admin.gamification.rewards')->with('success', 'Reward deleted. Past requests are kept.');
    }

    private function validateReward(Request $request): array
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:1000'],
            'icon' => ['required', Rule::in(['🎁', '📜', '⏳', '🎟️', '📚', '☕', '🧢', '👕', '🎧', '🍕', '🌟', '🏆', '🎒', '✏️'])],
            'cost' => ['required', 'integer', 'min:1', 'max:1000000'],
            'stock' => ['nullable', 'integer', 'min:0', 'max:100000'],
            'is_active' => ['boolean'],
        ]);
        $data['is_active'] = $request->boolean('is_active');

        return $data;
    }

    /* ---------------- Requests ---------------- */

    public function redemptions(Request $request)
    {
        $status = in_array($request->query('status'), ['pending', 'approved', 'rejected', 'all'], true) ? $request->query('status') : 'pending';

        return view('orgadmin.gamification.redemptions', [
            'status' => $status,
            'requests' => RewardRedemption::where('organization_id', $this->org()->id)
                ->when($status !== 'all', fn ($q) => $q->where('status', $status))
                ->with(['user:id,name,email', 'handler:id,name'])
                ->latest()->paginate(25)->withQueryString(),
            'counts' => RewardRedemption::where('organization_id', $this->org()->id)
                ->selectRaw('status, COUNT(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    public function handleRedemption(Request $request, RewardRedemption $redemption)
    {
        abort_unless($redemption->organization_id === $this->org()->id, 404);
        $data = $request->validate([
            'decision' => ['required', 'in:approve,reject'],
            'admin_note' => ['nullable', 'string', 'max:500'],
        ]);

        $data['decision'] === 'approve'
            ? $this->game->approve($redemption, auth()->user(), $data['admin_note'] ?? null)
            : $this->game->reject($redemption, auth()->user(), $data['admin_note'] ?? null);

        return back()->with('success', $data['decision'] === 'approve'
            ? "Approved \"{$redemption->reward_title}\" for {$redemption->user->name}."
            : "Declined. {$redemption->points} points went back to {$redemption->user->name}.");
    }

    private function own(Badge $badge): void
    {
        abort_unless($badge->organization_id === $this->org()->id, 404);
    }
}
