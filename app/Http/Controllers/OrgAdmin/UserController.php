<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Support\ActivityLog;
use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules;
use Symfony\Component\HttpFoundation\StreamedResponse;

class UserController extends Controller
{
    public function index(Request $request)
    {
        $organization = auth()->user()->organization;

        $query = $organization->users();

        // Filter by role
        if ($request->filled('role') && $request->role !== 'all') {
            $query->where('role', $request->role);
        }

        // Filter by status
        if ($request->filled('status')) {
            $query->where('is_active', $request->status === 'active');
        }

        // Search
        if ($request->filled('search')) {
            $query->where(function ($q) use ($request) {
                $q->where('name', 'like', '%' . $request->search . '%')
                  ->orWhere('email', 'like', '%' . $request->search . '%');
            });
        }

        $users = $query->latest()->paginate(15)->withQueryString();

        return view('orgadmin.users.index', compact('users', 'organization'));
    }

    public function create()
    {
        $organization = auth()->user()->organization;
        $staffRoles = $this->staffRoles();

        return view('orgadmin.users.create', compact('organization', 'staffRoles'));
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users'],
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
            'role' => ['required', 'in:org_admin,teacher,student'],
            'phone' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
            'staff_role_id' => $this->staffRoleRule(),
        ]);
        $validated['staff_role_id'] = $validated['role'] === 'teacher' ? ($validated['staff_role_id'] ?? null) : null;

        $validated['organization_id'] = auth()->user()->organization_id;
        $validated['password'] = Hash::make($validated['password']);
        $validated['is_active'] = $request->has('is_active');

        $user = User::forceCreate($validated);
        ActivityLog::record('user.created', $user, "Created {$this->roleName($user)} {$user->name} ({$user->email})");

        return redirect()->route('admin.users.index')
            ->with('success', 'User created successfully!');
    }

    public function show(User $user)
    {
        $this->authorizeOrganization($user);

        return view('orgadmin.users.show', compact('user'));
    }

    public function edit(User $user)
    {
        $this->authorizeOrganization($user);

        $staffRoles = $this->staffRoles();

        return view('orgadmin.users.edit', compact('user', 'staffRoles'));
    }

    public function update(Request $request, User $user)
    {
        $this->authorizeOrganization($user);

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email,' . $user->id],
            'role' => ['required', 'in:org_admin,teacher,student'],
            'phone' => ['nullable', 'string', 'max:20'],
            'is_active' => ['boolean'],
            'staff_role_id' => $this->staffRoleRule(),
        ]);
        $validated['staff_role_id'] = $validated['role'] === 'teacher' ? ($validated['staff_role_id'] ?? null) : null;

        $validated['is_active'] = $request->has('is_active');

        // Update password if provided
        if ($request->filled('password')) {
            $request->validate([
                'password' => ['confirmed', Rules\Password::defaults()],
            ]);
            $validated['password'] = Hash::make($request->password);
        }

        $before = $user->only(['name', 'email', 'role', 'staff_role_id', 'is_active', 'phone']);
        $user->forceFill($validated)->save();
        $changed = ActivityLog::changedKeys($before, $user->only(array_keys($before)));
        if ($request->filled('password')) {
            $changed[] = 'password';
        }
        if ($changed) {
            ActivityLog::record('user.updated', $user, "Changed {$user->name}: " . implode(', ', $changed), ['changed' => $changed,
                'role' => $before['role'] !== $user->role ? [$before['role'], $user->role] : null]);
        }

        return redirect()->route('admin.users.index')
            ->with('success', 'User updated successfully!');
    }

    public function destroy(User $user)
    {
        $this->authorizeOrganization($user);

        // Prevent deleting self
        if ($user->id === auth()->id()) {
            return back()->withErrors(['error' => 'You cannot delete yourself!']);
        }

        // courses.teacher_id cascades on delete, so hand this user's courses
        // to the admin doing the deletion instead of losing them.
        $reassigned = \App\Models\Course::withTrashed()
            ->where('teacher_id', $user->id)
            ->update(['teacher_id' => auth()->id()]);

        $user->delete();
        ActivityLog::record('user.deleted', null, "Deleted {$this->roleName($user)} {$user->name} ({$user->email})", ['user_id' => $user->id]);

        $message = 'User deleted successfully!';
        if ($reassigned) {
            $message .= " {$reassigned} " . \Illuminate\Support\Str::plural('course', $reassigned) . ' reassigned to you.';
        }

        return redirect()->route('admin.users.index')
            ->with('success', $message);
    }

    /**
     * Quick activate / deactivate toggle.
     */
    public function toggleStatus(User $user)
    {
        $this->authorizeOrganization($user);

        if ($user->id === auth()->id()) {
            return back()->withErrors(['error' => 'You cannot change your own status!']);
        }

        $user->update(['is_active' => ! $user->is_active]);
        ActivityLog::record('user.updated', $user, ($user->is_active ? 'Activated ' : 'Deactivated ') . $user->name, ['changed' => ['is_active']]);

        return back()->with('success', 'User status updated successfully!');
    }

    /**
     * Download a ready-to-fill CSV template for bulk import.
     */
    public function downloadTemplate(): StreamedResponse
    {
        $filename = 'users_import_template.csv';

        $headers = [
            'Content-Type' => 'text/csv',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $columns = ['name', 'email', 'role', 'phone', 'password', 'is_active'];

        $sampleRows = [
            ['John Teacher', 'john.teacher@example.com', 'teacher', '9876543210', '', '1'],
            ['Jane Student', 'jane.student@example.com', 'student', '', 'Secret@123', '1'],
        ];

        return response()->stream(function () use ($columns, $sampleRows) {
            $handle = fopen('php://output', 'w');
            fputcsv($handle, $columns);
            foreach ($sampleRows as $row) {
                fputcsv($handle, $row);
            }
            fclose($handle);
        }, 200, $headers);
    }

    /**
     * Bulk import users from an uploaded CSV file.
     *
     * Expected columns (header row required):
     * name, email, role, phone (optional), password (optional), is_active (optional)
     * - Blank password  -> a random password is generated.
     * - Blank is_active  -> defaults to active (1).
     */
    public function import(Request $request)
    {
        $request->validate([
            'csv_file' => ['required', 'file', 'mimes:csv,txt', 'max:2048'],
        ]);

        $path = $request->file('csv_file')->getRealPath();
        $handle = fopen($path, 'r');

        if ($handle === false) {
            return back()->withErrors(['csv_file' => 'Could not read the uploaded file.']);
        }

        // Read + normalise the header row.
        $header = fgetcsv($handle);
        if ($header === false) {
            fclose($handle);
            return back()->withErrors(['csv_file' => 'The CSV file is empty.']);
        }
        $header = array_map(fn ($h) => strtolower(trim($h)), $header);

        $required = ['name', 'email', 'role'];
        foreach ($required as $col) {
            if (! in_array($col, $header, true)) {
                fclose($handle);
                return back()->withErrors([
                    'csv_file' => "Missing required column \"{$col}\". Please use the provided template.",
                ]);
            }
        }

        $organizationId = auth()->user()->organization_id;

        $created = 0;
        $skipped = 0;
        $errors = [];
        $line = 1; // header is line 1

        while (($row = fgetcsv($handle)) !== false) {
            $line++;

            // Skip completely blank lines.
            if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                continue;
            }

            $data = [];
            foreach ($header as $i => $colName) {
                $data[$colName] = isset($row[$i]) ? trim($row[$i]) : null;
            }

            $plainPassword = $data['password'] ?? '';
            if ($plainPassword === '' || $plainPassword === null) {
                $plainPassword = Str::password(12);
            }

            $isActive = isset($data['is_active'])
                ? in_array(strtolower((string) $data['is_active']), ['1', 'yes', 'true', 'active'], true)
                : true;

            $validator = Validator::make($data, [
                'name' => ['required', 'string', 'max:255'],
                'email' => ['required', 'string', 'email', 'max:255', 'unique:users,email'],
                'role' => ['required', 'in:org_admin,teacher,student'],
                'phone' => ['nullable', 'string', 'max:20'],
            ]);

            if ($validator->fails()) {
                $skipped++;
                $errors[] = "Row {$line}: " . implode(' ', $validator->errors()->all());
                continue;
            }

            User::create([
                'organization_id' => $organizationId,
                'name' => $data['name'],
                'email' => $data['email'],
                'role' => $data['role'],
                'phone' => $data['phone'] ?? null,
                'password' => Hash::make($plainPassword),
                'is_active' => $isActive,
            ]);

            $created++;
        }

        fclose($handle);

        if ($created > 0) {
            ActivityLog::record('user.imported', null, "Imported {$created} " . str('user')->plural($created) . ' from a CSV file', ['count' => $created]);
        }
        $summary = "{$created} user(s) imported successfully.";
        if ($skipped > 0) {
            $summary .= " {$skipped} row(s) skipped.";
        }

        if (! empty($errors)) {
            // Keep the detail list reasonable.
            $shown = array_slice($errors, 0, 15);
            return redirect()->route('admin.users.index')
                ->with('success', $summary)
                ->with('import_errors', $shown);
        }

        return redirect()->route('admin.users.index')->with('success', $summary);
    }

    // Helper method to check organization
    /** Settings → Users → edit: "Reset two-factor" (lost phone and recovery codes). */
    public function resetTwoFactor(User $user, \App\Security\TwoFactor $twoFactor)
    {
        $this->authorizeOrganization($user);
        abort_if($user->id === auth()->id(), 403, 'Use your own security page to change your two-factor sign-in.');
        $twoFactor->disable($user, auth()->user());

        return back()->with('success', "Two-factor sign-in was reset for {$user->name}.");
    }

    private function staffRoles()
    {
        return \App\Models\StaffRole::where('organization_id', auth()->user()->organization_id)->where('is_default', false)->orderBy('name')->get();
    }

    private function staffRoleRule(): array
    {
        return ['nullable', 'integer', \Illuminate\Validation\Rule::exists('staff_roles', 'id')
            ->where('organization_id', auth()->user()->organization_id)->where('is_default', 0)];
    }

    private function roleName(User $user): string
    {
        return ['org_admin' => 'administrator', 'teacher' => 'teacher', 'student' => 'student'][$user->role] ?? $user->role;
    }

    private function authorizeOrganization(User $user)
    {
        if ($user->organization_id !== auth()->user()->organization_id) {
            abort(403, 'Unauthorized access to this user.');
        }
    }
}
