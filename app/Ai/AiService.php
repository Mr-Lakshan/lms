<?php

namespace App\Ai;

use App\Models\Organization;
use App\Models\User;
use App\Services\PlatformSettings;
use Illuminate\Support\Facades\DB;

/**
 * Which AI key an organization uses, whether a feature is on, cost limits and the usage log.
 *
 * Key: the organization's own key when it entered one, otherwise the super admin's platform key
 * (System Settings → AI), limited to a number of requests per organization per month.
 */
class AiService
{
    public const FEATURES = [
        'grading' => ['Grading assistant', 'Teachers can ask AI for a suggested mark and feedback on essay / short answers and typed assignments, plus an "AI-written?" estimate. The teacher always decides; nothing reaches the student until they save.'],
        'chatbot' => ['Study assistant chat', 'Students get a chat button that answers questions about their courses and how to use the LMS. It explains instead of giving quiz or assignment answers.'],
        'recommendations' => ['Course recommendations', 'Students see "Recommended for you" courses with a short reason. Without AI the list is still shown, with simple reasons.'],
    ];

    public function __construct(private PlatformSettings $platform)
    {
    }

    /** Organization AI settings with defaults (features on). */
    public function settings(Organization $org): array
    {
        $saved = (array) ($org->ai_settings ?? []);

        return [
            'features' => array_merge(array_fill_keys(array_keys(self::FEATURES), true), (array) ($saved['features'] ?? [])),
            'own_key' => (bool) ($saved['own_key'] ?? false),
            'provider' => $saved['provider'] ?? 'openai',
            'model' => $saved['model'] ?? null,
            'api_key' => $saved['api_key'] ?? null,
        ];
    }

    public function platformConfigured(): bool
    {
        return (bool) $this->platform->get('ai_api_key') && isset(AiClient::PROVIDERS[$this->platform->get('ai_provider', 'openai')]);
    }

    /** [provider, model, key, owner] the organization's requests use, or null when no key is available. */
    public function connection(Organization $org): ?array
    {
        $s = $this->settings($org);
        if ($s['own_key'] && $s['api_key']) {
            return [$s['provider'], $s['model'] ?: AiClient::defaultModel($s['provider']), $s['api_key'], 'organization'];
        }
        if ($this->platformConfigured()) {
            $provider = $this->platform->get('ai_provider', 'openai');

            return [$provider, $this->platform->get('ai_model') ?: AiClient::defaultModel($provider), $this->platform->get('ai_api_key'), 'platform'];
        }

        return null;
    }

    /** Feature switched on and a key available (the monthly limit is checked when a request is made). */
    public function enabled(?Organization $org, string $feature): bool
    {
        return $org !== null && ($this->settings($org)['features'][$feature] ?? false) && $this->connection($org) !== null;
    }

    public function monthlyLimit(): int
    {
        return (int) $this->platform->get('ai_monthly_limit', 0);
    }

    /** Requests this month (all, and those charged to the platform key). */
    public function usageThisMonth(?Organization $org = null): array
    {
        $rows = DB::table('ai_usage')
            ->when($org, fn ($q) => $q->where('organization_id', $org->id))
            ->where('created_at', '>=', now()->startOfMonth())
            ->selectRaw('key_owner, COUNT(*) as requests, SUM(input_tokens) as input_tokens, SUM(output_tokens) as output_tokens')
            ->groupBy('key_owner')->get()->keyBy('key_owner');

        $sum = fn (string $col) => (int) $rows->sum($col);

        return [
            'requests' => $sum('requests'),
            'platform_requests' => (int) ($rows['platform']->requests ?? 0),
            'tokens' => $sum('input_tokens') + $sum('output_tokens'),
        ];
    }

    public function limitReached(Organization $org): bool
    {
        $limit = $this->monthlyLimit();
        $conn = $this->connection($org);

        return $limit > 0 && $conn && $conn[3] === 'platform' && $this->usageThisMonth($org)['platform_requests'] >= $limit;
    }

    /**
     * Make one AI request for a feature and log it.
     *
     * @throws AiException when the feature is off, no key is set, the limit is reached or the provider fails.
     */
    public function ask(Organization $org, ?User $user, string $feature, string $system, array $messages, int $maxTokens = 800, bool $json = false, int $timeout = 60): string
    {
        if ($feature !== 'test' && ! ($this->settings($org)['features'][$feature] ?? false)) {
            throw new AiException('This AI feature is switched off for your organization.');
        }
        $conn = $this->connection($org);
        if (! $conn) {
            throw new AiException('AI is not set up yet. An administrator needs to add an AI key.');
        }
        if ($this->limitReached($org)) {
            throw new AiException("Your organization has used this month's AI allowance. It resets on the 1st, or an admin can add the organization's own AI key.");
        }

        return $this->send($conn, $org->id, $user?->id, $feature, $system, $messages, $maxTokens, $json, $timeout);
    }

    /** Check a key without saving anything: returns the model's reply. */
    public function test(string $provider, string $model, string $key, ?int $orgId = null, ?int $userId = null): string
    {
        $owner = $orgId ? 'organization' : 'platform';

        return $this->send([$provider, $model ?: AiClient::defaultModel($provider), $key, $owner], $orgId, $userId, 'test',
            'You are a connection test. Reply with exactly: OK', [['role' => 'user', 'content' => 'Say OK']], 20, false, 30);
    }

    private function send(array $conn, ?int $orgId, ?int $userId, string $feature, string $system, array $messages, int $maxTokens, bool $json, int $timeout = 60): string
    {
        [$provider, $model, $key, $owner] = $conn;
        $client = new AiClient($provider, $key, $model, $timeout);

        $log = fn (bool $ok, int $in = 0, int $out = 0) => DB::table('ai_usage')->insert([
            'organization_id' => $orgId, 'user_id' => $userId, 'feature' => $feature, 'provider' => $provider,
            'model' => \Illuminate\Support\Str::limit($model, 100, ''), 'key_owner' => $owner,
            'input_tokens' => $in, 'output_tokens' => $out, 'success' => $ok, 'created_at' => now(),
        ]);

        try {
            $result = $client->complete($system, $messages, $maxTokens, $json);
        } catch (AiException $e) {
            $log(false);
            throw $e;
        }
        $log(true, $result['input_tokens'], $result['output_tokens']);

        if (trim($result['text']) === '') {
            throw new AiException('The AI returned an empty answer. Please try again.');
        }

        return $result['text'];
    }
}
