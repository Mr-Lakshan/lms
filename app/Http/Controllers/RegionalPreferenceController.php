<?php

namespace App\Http\Controllers;

use App\Support\Regional;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/** A user's own language and timezone (profile page). Empty = follow the organization. */
class RegionalPreferenceController extends Controller
{
    public function update(Request $request)
    {
        $data = $request->validate([
            'locale' => ['nullable', Rule::in(array_keys(Regional::enabledLanguages()))],
            'timezone' => ['nullable', Rule::in(\DateTimeZone::listIdentifiers())],
        ]);

        $request->user()->forceFill([
            'locale' => $data['locale'] ?? null,
            'timezone' => $data['timezone'] ?? null,
        ])->save();

        return back()->with('success', __('Language and timezone saved.'))->with('status', 'regional-updated');
    }
}
