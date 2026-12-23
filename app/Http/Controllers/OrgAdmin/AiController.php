<?php

namespace App\Http\Controllers\OrgAdmin;

use App\Ai\AiClient;
use App\Ai\AiException;
use App\Ai\AiService;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Settings → AI: which AI features the organization uses, and optionally its own AI key. */
class AiController extends Controller
{
    public function settings(AiService $ai)
    {
        $org = auth()->user()->organization;
        $settings = $ai->settings($org);

        $byFeature = DB::table('ai_usage')->where('organization_id', $org->id)->where('created_at', '>=', now()->startOfMonth())
            ->where('feature', '!=', 'test')->selectRaw('feature, COUNT(*) as n')->groupBy('feature')->pluck('n', 'feature');

        return view('orgadmin.ai.settings', [
            'settings' => $settings,
            'hasOwnKey' => ! empty($settings['api_key']),
            'connection' => $ai->connection($org),
            'platformAvailable' => $ai->platformConfigured(),
            'usage' => $ai->usageThisMonth($org),
            'byFeature' => $byFeature,
            'limit' => $ai->monthlyLimit(),
            'limitReached' => $ai->limitReached($org),
        ]);
    }

    public function update(Request $request, AiService $ai)
    {
        $org = auth()->user()->organization;
        $current = $ai->settings($org);

        $data = $request->validate([
            'features' => ['array'],
            'features.*' => ['boolean'],
            'own_key' => ['boolean'],
            'provider' => ['required_if:own_key,1', 'nullable', Rule::in(array_keys(AiClient::PROVIDERS))],
            'model' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:\/-]+$/'],
            'api_key' => ['nullable', 'string', 'max:500'],
        ], ['model.regex' => 'The model name can only contain letters, numbers, dots, dashes, colons and slashes.']);

        $ownKey = $request->boolean('own_key');
        $provider = $data['provider'] ?? $current['provider'];
        $key = ($data['api_key'] ?? '') !== '' ? $data['api_key'] : $current['api_key'];
        if ($request->boolean('clear_api_key') || $provider !== $current['provider'] && ($data['api_key'] ?? '') === '') {
            $key = null; // a key belongs to one provider
        }
        if ($ownKey && ! $key) {
            return back()->withErrors(['api_key' => 'Enter your organization\'s API key, or untick "Use our own AI key".'])->withInput();
        }

        $org->ai_settings = [
            'features' => collect(AiService::FEATURES)->keys()->mapWithKeys(fn ($f) => [$f => (bool) ($data['features'][$f] ?? false)])->all(),
            'own_key' => $ownKey,
            'provider' => $provider,
            'model' => $data['model'] ?? null,
            'api_key' => $key,
        ];
        $org->save();

        return redirect()->route('admin.ai.settings')->with('success', 'AI settings saved.');
    }

    public function test(AiService $ai)
    {
        $org = auth()->user()->organization;
        $conn = $ai->connection($org);
        if (! $conn) {
            return back()->with('error', 'There is no AI key to test yet.');
        }

        [$provider, $model, $key, $owner] = $conn;
        try {
            $ai->test($provider, $model, $key, $org->id, auth()->id());
        } catch (AiException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'AI is working: connected to ' . AiClient::label($provider) . " ({$model}) with " . ($owner === 'organization' ? 'your own key.' : 'the platform key.'));
    }
}
