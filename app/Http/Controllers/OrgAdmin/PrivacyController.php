<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Mail\AccountDeletedMail;
use App\Models\DeletionRequest;
use App\Models\User;
use App\Notifications\DeletionRejectedNotification;
use App\Services\OrganizationMailer;
use App\Services\PrivacyService;
use App\Support\ActivityLog;
use Illuminate\Http\Request;

/** Users → Deletion requests, and per-user "Download data" / "Delete personal data" (Phase 14.1, GDPR). */
class PrivacyController extends Controller
{
    public function index()
    {
        $orgId = auth()->user()->organization_id;

        return view('orgadmin.privacy.index', [
            'pending' => DeletionRequest::where('organization_id', $orgId)->pending()->with('user')->oldest()->get(),
            'history' => DeletionRequest::where('organization_id', $orgId)->where('status', '!=', 'pending')->with('user', 'decider')->latest('id')->limit(30)->get(),
        ]);
    }

    public function approve(DeletionRequest $deletionRequest, PrivacyService $privacy)
    {
        $this->authorizeRequest($deletionRequest);
        abort_unless($deletionRequest->status === 'pending', 404);

        $this->eraseAndTell($deletionRequest->user, $privacy);

        return redirect()->route('admin.privacy.index')->with('success', 'Account deleted. The personal data was removed; results and payments are kept anonymously.');
    }

    public function reject(Request $request, DeletionRequest $deletionRequest)
    {
        $this->authorizeRequest($deletionRequest);
        abort_unless($deletionRequest->status === 'pending', 404);
        $data = $request->validate(['note' => ['required', 'string', 'max:1000']]);

        $deletionRequest->update(['status' => 'rejected', 'note' => $data['note'], 'decided_by' => auth()->id(), 'decided_at' => now()]);
        $deletionRequest->user?->notify(new DeletionRejectedNotification($deletionRequest));
        ActivityLog::record('privacy.rejected', $deletionRequest, 'Declined the account deletion request of ' . ($deletionRequest->user?->name ?? 'a user'));

        return redirect()->route('admin.privacy.index')->with('success', 'Request declined. The person was told why.');
    }

    public function exportUser(User $user, PrivacyService $privacy)
    {
        $this->authorizeUser($user);
        ActivityLog::record('privacy.export', $user, "Downloaded the personal data of {$user->name}");

        return response()->streamDownload(function () use ($privacy, $user) {
            echo json_encode($privacy->export($user), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
        }, 'personal-data-' . $user->id . '-' . now()->format('Y-m-d') . '.json', ['Content-Type' => 'application/json; charset=UTF-8']);
    }

    public function eraseUser(Request $request, User $user, PrivacyService $privacy)
    {
        $this->authorizeUser($user);
        abort_if($user->id === auth()->id(), 403, 'You can\'t delete your own account here.');
        abort_if($user->role === 'org_admin', 403, 'Change this person to another role first.');
        $request->validate(['confirm' => ['required', 'in:DELETE']], ['confirm.in' => 'Type DELETE in capitals to confirm.']);

        $this->eraseAndTell($user, $privacy);

        return redirect()->route('admin.users.index')->with('success', 'Personal data deleted. The account is now "Deleted user #' . $user->id . '".');
    }

    private function eraseAndTell(?User $user, PrivacyService $privacy): void
    {
        abort_unless($user, 404);
        $name = $user->name;
        $email = $user->email;
        $org = $user->organization;

        $privacy->erase($user, auth()->user());

        try {
            $mail = new AccountDeletedMail($name, $org?->name ?? config('app.name'));
            $org ? app(OrganizationMailer::class)->for($org)->to($email, $name)->send($mail) : \Illuminate\Support\Facades\Mail::to($email)->send($mail);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    private function authorizeRequest(DeletionRequest $request): void
    {
        abort_unless($request->organization_id === auth()->user()->organization_id, 404);
    }

    private function authorizeUser(User $user): void
    {
        abort_unless($user->organization_id === auth()->user()->organization_id, 403);
    }
}
