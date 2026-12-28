<?php

namespace App\Http\Controllers\Student;

use App\Http\Controllers\Controller;
use App\Models\Enrollment;
use App\Models\LessonProgress;
use App\Models\QuizAttempt;
use App\Services\MediaService;
use App\Services\ProgressService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Password;

class ProfileController extends Controller
{
    public function show(ProgressService $progress)
    {
        $user = auth()->user();
        $graded = QuizAttempt::where('user_id', $user->id)->where('status', 'graded');

        $stats = [
            'courses_enrolled' => Enrollment::where('user_id', $user->id)->whereIn('status', ['active', 'completed'])->count(),
            'courses_completed' => Enrollment::where('user_id', $user->id)->where('status', 'completed')->count(),
            'lessons_completed' => LessonProgress::where('user_id', $user->id)->whereNotNull('completed_at')->count(),
            'time_spent' => ProgressService::formatDuration($progress->timeSpent($user)),
            'quizzes_taken' => QuizAttempt::where('user_id', $user->id)->submitted()->count(),
            'quizzes_passed' => (clone $graded)->where('passed', true)->distinct('quiz_id')->count('quiz_id'),
            'average_score' => round((float) (clone $graded)->avg('percentage'), 1),
        ];

        $certificates = $user->certificates()->valid()->latest('issued_at')->get();

        return view('student.profile', compact('user', 'stats', 'certificates'));
    }

    public function update(Request $request, MediaService $media)
    {
        $user = auth()->user();

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')->ignore($user->id)],
            'phone' => 'nullable|string|max:30',
            'avatar' => 'nullable|image|mimes:jpeg,jpg,png,webp|max:' . config('lms.uploads.max_kb.avatar'),
            'remove_avatar' => 'nullable|boolean',
        ]);

        if ($request->boolean('remove_avatar') && $user->avatar) {
            $media->delete($user->avatar);
            $user->avatar = null;
        }

        if ($request->hasFile('avatar')) {
            $media->delete($user->avatar);
            $user->avatar = $media->store($request->file('avatar'), 'avatars', 'avatar', $user, $user->organization_id);
        }

        if ($validated['email'] !== $user->email) {
            $user->email_verified_at = null;
        }

        $user->fill([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone' => $validated['phone'] ?? null,
        ])->save();

        return redirect()->route('student.profile')->with('success', 'Profile updated.');
    }

    public function password(Request $request)
    {
        $validated = $request->validateWithBag('password', [
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $request->user()->update(['password' => Hash::make($validated['password'])]);
        \App\Support\ActivityLog::record('auth.password_changed', $request->user(), 'Changed password');

        return redirect()->route('student.profile')->with('success', 'Password changed.');
    }
}
