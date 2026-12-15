<?php

namespace App\Http\Controllers;

use App\Notifications\NotificationTypes;
use Illuminate\Http\Request;

/** In-app notifications (bell) and notification settings, for every role. */
class NotificationController extends Controller
{
    public function index(Request $request)
    {
        $user = $request->user();
        $unreadOnly = $request->boolean('unread');

        $notifications = ($unreadOnly ? $user->unreadNotifications() : $user->notifications())
            ->paginate(20)
            ->withQueryString();

        return view('notifications.index', [
            'notifications' => $notifications,
            'unreadOnly' => $unreadOnly,
            'unreadCount' => $user->unreadNotifications()->count(),
        ]);
    }

    /** Mark as read and go to what it's about. */
    public function open(Request $request, string $id)
    {
        $notification = $request->user()->notifications()->whereKey($id)->firstOrFail();
        $notification->markAsRead();

        return redirect()->to($this->safeUrl($notification->data['url'] ?? null));
    }

    public function markAllRead(Request $request)
    {
        $request->user()->unreadNotifications()->update(['read_at' => now()]);

        return back()->with('success', 'All notifications marked as read.');
    }

    public function destroyRead(Request $request)
    {
        $request->user()->readNotifications()->delete();

        return back()->with('success', 'Read notifications cleared.');
    }

    /** Small JSON endpoint the bell polls to update its badge. */
    public function count(Request $request)
    {
        return response()->json(['unread' => $request->user()->unreadNotifications()->count()]);
    }

    /* ---------- Preferences ---------- */

    public function preferences(Request $request)
    {
        $user = $request->user();
        $types = NotificationTypes::forRole($user->role);

        return view('notifications.preferences', [
            'types' => $types,
            'current' => collect($types)->mapWithKeys(fn ($t, $key) => [$key => [
                'database' => NotificationTypes::wants($user, $key, 'database'),
                'mail' => NotificationTypes::wants($user, $key, 'mail'),
            ]])->all(),
        ]);
    }

    public function updatePreferences(Request $request)
    {
        $user = $request->user();
        $input = (array) $request->input('prefs', []);

        $prefs = collect(NotificationTypes::forRole($user->role))->mapWithKeys(fn ($t, $key) => [$key => [
            'database' => ! empty($input[$key]['database']),
            'mail' => ! empty($input[$key]['mail']),
        ]])->all();

        $user->forceFill(['notification_preferences' => $prefs])->save();

        return back()->with('success', 'Notification settings saved.');
    }

    /** Only follow links inside this app. */
    private function safeUrl(?string $url): string
    {
        $home = route('dashboard');
        if (! $url) {
            return $home;
        }

        $base = rtrim(config('app.url'), '/');
        if (str_starts_with($url, '/') && ! str_starts_with($url, '//')) {
            return $url;
        }
        if (str_starts_with($url, $base . '/') || $url === $base || parse_url($url, PHP_URL_HOST) === request()->getHost()) {
            return $url;
        }

        return $home;
    }
}
