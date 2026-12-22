<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Reward;
use App\Services\GamificationService;
use Illuminate\Http\Request;

/** Student side of gamification: points, level, badges, streak and rewards. */
class AchievementsController extends Controller
{
    public function __construct(private GamificationService $game)
    {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        if (! $this->game->participates($user)) {
            return redirect()->route('student.dashboard')->with('error', 'Achievements are turned off for your organization.');
        }

        $settings = $this->game->settings($user->organization);

        return view('student.achievements.index', [
            'user' => $user,
            'level' => $this->game->level((int) $user->points, $settings),
            'levels' => $settings['levels'],
            'balance' => $user->pointsBalance(),
            'streak' => $this->game->currentStreak($user),
            'badges' => $this->game->badgeProgress($user),
            'history' => $user->pointTransactions()->with('course:id,title')->latest('id')->paginate(15),
            'rankAll' => $settings['show_leaderboard'] ? $this->game->rankOf($user, 'all') : null,
            'rankWeek' => $settings['show_leaderboard'] ? $this->game->rankOf($user, 'week') : null,
            'showLeaderboard' => (bool) $settings['show_leaderboard'],
            'pointValues' => $settings['points'],
            'hasRewards' => Reward::where('organization_id', $user->organization_id)->where('is_active', true)->exists(),
        ]);
    }

    public function rewards(Request $request)
    {
        $user = $request->user();
        if (! $this->game->participates($user)) {
            return redirect()->route('student.dashboard')->with('error', 'Rewards are turned off for your organization.');
        }

        return view('student.achievements.rewards', [
            'rewards' => Reward::where('organization_id', $user->organization_id)->where('is_active', true)->orderBy('cost')->get(),
            'balance' => $user->pointsBalance(),
            'requests' => $user->redemptions()->latest()->limit(30)->get(),
        ]);
    }

    public function redeem(Request $request, Reward $reward)
    {
        $user = $request->user();
        abort_unless($this->game->participates($user) && $reward->organization_id === $user->organization_id, 404);

        $data = $request->validate(['note' => ['nullable', 'string', 'max:500']]);
        $this->game->redeem($user, $reward, $data['note'] ?? null);

        return redirect()->to(route('student.rewards') . '#my-requests')
            ->with('success', 'Request sent! ' . number_format($reward->cost) . ' points are reserved while an admin reviews it.');
    }
}
