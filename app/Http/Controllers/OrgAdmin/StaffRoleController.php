<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Http\Controllers\Controller;
use App\Models\StaffRole;
use App\Models\User;
use App\Support\ActivityLog;
use App\Support\StaffPermissions;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** Users → Staff roles: what teachers may do (Phase 14.1). */
class StaffRoleController extends Controller
{
    public function index()
    {
        $org = auth()->user()->organization;
        $default = StaffPermissions::defaultRole($org);
        $roles = StaffRole::where('organization_id', $org->id)->where('is_default', false)->orderBy('name')->get();

        $teachers = User::where('organization_id', $org->id)->where('role', 'teacher')->orderBy('name')->get(['id', 'name', 'staff_role_id']);
        $members = $teachers->groupBy(fn ($t) => $roles->contains('id', $t->staff_role_id) ? $t->staff_role_id : $default->id);

        return view('orgadmin.roles.index', compact('default', 'roles', 'members'));
    }

    public function store(Request $request)
    {
        $org = auth()->user()->organization;
        $data = $this->validated($request);

        $role = StaffRole::create(['organization_id' => $org->id, 'is_default' => false] + $data);
        ActivityLog::record('role.created', $role, "Created staff role \"{$role->name}\"", ['permissions' => $role->permissions]);

        return redirect()->to(route('admin.roles.index') . '#role-' . $role->id)->with('success', "Role \"{$role->name}\" created. Assign it to teachers on their user page.");
    }

    public function update(Request $request, StaffRole $staffRole)
    {
        $this->authorizeRole($staffRole);
        $data = $this->validated($request, $staffRole);
        if ($staffRole->is_default) {
            $data['name'] = $staffRole->name; // the built-in role keeps its name
        }

        $before = (array) $staffRole->permissions;
        $staffRole->update($data);
        $added = array_values(array_diff($staffRole->permissions, $before));
        $removed = array_values(array_diff($before, $staffRole->permissions));
        ActivityLog::record('role.updated', $staffRole, "Changed staff role \"{$staffRole->name}\"", array_filter(['added' => $added, 'removed' => $removed]));

        return redirect()->to(route('admin.roles.index') . '#role-' . $staffRole->id)->with('success', "Role \"{$staffRole->name}\" saved.");
    }

    public function destroy(StaffRole $staffRole)
    {
        $this->authorizeRole($staffRole);
        abort_if($staffRole->is_default, 403, 'The built-in Teacher role can\'t be deleted.');

        $count = $staffRole->users()->count();
        $staffRole->delete(); // its teachers fall back to the Teacher role
        ActivityLog::record('role.deleted', null, "Deleted staff role \"{$staffRole->name}\"" . ($count ? " ({$count} " . str('teacher')->plural($count) . ' moved to Teacher)' : ''));

        return redirect()->route('admin.roles.index')->with('success', "Role \"{$staffRole->name}\" deleted." . ($count ? " Its {$count} " . str('teacher')->plural($count) . ' now use the Teacher role.' : ''));
    }

    private function validated(Request $request, ?StaffRole $role = null): array
    {
        $data = $request->validate([
            'name' => [$role?->is_default ? 'nullable' : 'required', 'string', 'max:60',
                Rule::unique('staff_roles', 'name')->where('organization_id', auth()->user()->organization_id)->ignore($role?->id)],
            'description' => ['nullable', 'string', 'max:255'],
            'permissions' => ['array'],
            'permissions.*' => [Rule::in(array_keys(StaffPermissions::PERMISSIONS))],
        ]);

        // Keep the list's order.
        $data['permissions'] = array_values(array_intersect(array_keys(StaffPermissions::PERMISSIONS), $data['permissions'] ?? []));

        return $data;
    }

    private function authorizeRole(StaffRole $role): void
    {
        abort_unless($role->organization_id === auth()->user()->organization_id, 404);
    }
}
