<?php

namespace App\Http\Controllers;

use App\Models\Course;
use App\Models\Enrollment;
use App\Services\GamificationService;
use Illuminate\Http\Request;

/** Leaderboard for students and staff: whole organization or one course; week, month or all time. */
class LeaderboardController extends Controller
{
    public function index(Request $request, GamificationService $game)
    {
        $user = $request->user();
        $organization = $user->organization;
        $settings = $game->settings($organization);
        $student = $user->role === 'student';

        if (! $settings['enabled'] || ($student && ! $settings['show_leaderboard'])) {
            return redirect()->route($student ? 'student.dashboard' : 'admin.gamification.settings')
                ->with('error', $settings['enabled'] ? 'The leaderboard is hidden for your organization.' : 'Gamification is turned off.');
        }

        // Courses the viewer can filter by.
        $courses = $student
            ? Course::whereIn('id', Enrollment::where('user_id', $user->id)->whereIn('status', ['active', 'completed'])->pluck('course_id'))
                ->where('organization_id', $organization->id)->orderBy('title')->get(['id', 'title'])
            : Course::manageableBy($user)->orderBy('title')->get(['id', 'title']);

        $period = in_array($request->query('period'), ['week', 'month', 'all'], true) ? $request->query('period') : 'month';
        $courseId = (int) $request->query('course') ?: null;
        if ($courseId && ! $courses->contains('id', $courseId)) {
            $courseId = null;
        }

        $rows = $game->leaderboard($organization, $period, $courseId, 25)->map(function ($row) use ($game, $settings) {
            $row['level'] = $game->level((int) $row['user']->points, $settings);
            return $row;
        });

        return view('leaderboard.index', [
            'rows' => $rows,
            'me' => $student ? $game->rankOf($user, $period, $courseId) : null,
            'period' => $period,
            'courseId' => $courseId,
            'courses' => $courses,
            'isStudent' => $student,
        ]);
    }
}
