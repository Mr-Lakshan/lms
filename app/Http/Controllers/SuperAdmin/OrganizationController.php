<?php

namespace App\Http\Controllers\SuperAdmin;

use App\Http\Controllers\Controller;
use App\Models\Organization;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class OrganizationController extends Controller
{
    public function index()
    {
        $organizations = Organization::withCount('users')->latest()->paginate(10);
        return view('superadmin.organizations.index', compact('organizations'));
    }

    public function create()
    {
        return view('superadmin.organizations.create');
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:organizations,email',
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'status' => 'required|in:active,inactive,suspended',
        ]);

        $validated['slug'] = Str::slug($validated['name']);
        $validated['license_key'] = Organization::generateLicenseKey();

        Organization::create($validated);

        return redirect()->route('superadmin.organizations.index')
            ->with('success', 'Organization created successfully!');
    }

    public function show(Organization $organization)
    {
        $organization->load('users');
        return view('superadmin.organizations.show', compact('organization'));
    }

    public function edit(Organization $organization)
    {
        return view('superadmin.organizations.edit', compact('organization'));
    }

    public function update(Request $request, Organization $organization)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:organizations,email,' . $organization->id,
            'phone' => 'nullable|string|max:20',
            'address' => 'nullable|string',
            'status' => 'required|in:active,inactive,suspended',
        ]);

        $organization->update($validated);

        return redirect()->route('superadmin.organizations.index')
            ->with('success', 'Organization updated successfully!');
    }

    public function destroy(Organization $organization)
    {
        $organization->delete();

        return redirect()->route('superadmin.organizations.index')
            ->with('success', 'Organization deleted successfully!');
    }
}