<?php

namespace App\Ai;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * One small client for OpenAI, Anthropic (Claude) and Google Gemini, using their HTTP APIs
 * directly (no SDK packages). Every call is one non-streaming request.
 */
class AiClient
{
    /** provider => [label, default model, where to get a key] */
    public const PROVIDERS = [
        'openai' => ['OpenAI (ChatGPT)', 'gpt-4.1-mini', 'https://platform.openai.com/api-keys'],
        'anthropic' => ['Anthropic (Claude)', 'claude-haiku-5-5', 'https://console.anthropic.com/settings/keys'],
        'gemini' => ['Google Gemini', 'gemini-2.5-flash', 'https://aistudio.google.com/app/apikey'],
    ];

    public function __construct(
        public readonly string $provider,
        private readonly string $apiKey,
        public readonly string $model,
        private readonly int $timeout = 60,
    ) {
        if (! isset(self::PROVIDERS[$provider])) {
            throw new AiException('Unknown AI provider.');
        }
    }

    public static function defaultModel(string $provider): string
    {
        return self::PROVIDERS[$provider][1] ?? '';
    }

    public static function label(string $provider): string
    {
        return self::PROVIDERS[$provider][0] ?? $provider;
    }

    /**
     * @param  array<int, array{role: 'user'|'assistant', content: string}>  $messages
     * @return array{text: string, input_tokens: int, output_tokens: int}
     */
    public function complete(string $system, array $messages, int $maxTokens = 800, bool $json = false): array
    {
        try {
            return match ($this->provider) {
                'openai' => $this->openai($system, $messages, $maxTokens, $json),
                'anthropic' => $this->anthropic($system, $messages, $maxTokens),
                'gemini' => $this->gemini($system, $messages, $maxTokens, $json),
            };
        } catch (ConnectionException $e) {
            throw new AiException($this->unreachable($e));
        } catch (\Illuminate\Http\Client\RequestException $e) {
            // Some servers' proxies / firewalls answer for the provider (e.g. 403 on CONNECT).
            $this->failIfError($e->response);
            throw new AiException($this->unreachable($e));
        }
    }

    /** "Could not be reached" with the real reason (logged in full), e.g. an SSL certificate problem. */
    private function unreachable(\Throwable $e): string
    {
        \Illuminate\Support\Facades\Log::warning('AI provider unreachable', ['provider' => $this->provider, 'error' => $e->getMessage()]);

        $error = $e->getMessage();
        $hint = match (true) {
            str_contains($error, 'cURL error 60') || str_contains($error, 'SSL certificate') =>
                " This server's PHP can't verify SSL certificates: set curl.cainfo and openssl.cafile in php.ini to a cacert.pem file (https://curl.se/ca/cacert.pem), then restart PHP.",
            str_contains($error, 'cURL error 28') || str_contains($error, 'timed out') => ' The request timed out.',
            str_contains($error, 'cURL error 6') || str_contains($error, 'resolve host') => " This server can't look up the provider's address (no internet or DNS).",
            default => '',
        };
        $reason = preg_match('/cURL error \d+: [^(]+/', $error, $m) ? trim($m[0]) : \Illuminate\Support\Str::limit($error, 160);

        return self::label($this->provider) . ' could not be reached (' . $reason . ').' . $hint;
    }

    private function http()
    {
        return Http::acceptJson()->asJson()->timeout($this->timeout)->connectTimeout(min(10, $this->timeout));
    }

    private function openai(string $system, array $messages, int $maxTokens, bool $json): array
    {
        $body = [
            'model' => $this->model,
            'messages' => array_merge([['role' => 'system', 'content' => $system]], $messages),
            'max_completion_tokens' => $maxTokens,
        ];
        if ($json) {
            $body['response_format'] = ['type' => 'json_object'];
        }

        $res = $this->http()->withToken($this->apiKey)->post('https://api.openai.com/v1/chat/completions', $body);
        $this->failIfError($res);

        return [
            'text' => (string) $res->json('choices.0.message.content'),
            'input_tokens' => (int) $res->json('usage.prompt_tokens'),
            'output_tokens' => (int) $res->json('usage.completion_tokens'),
        ];
    }

    private function anthropic(string $system, array $messages, int $maxTokens): array
    {
        $res = $this->http()
            ->withHeaders(['x-api-key' => $this->apiKey, 'anthropic-version' => '2023-06-01'])
            ->post('https://api.anthropic.com/v1/messages', [
                'model' => $this->model,
                'system' => $system,
                'max_tokens' => $maxTokens,
                'messages' => $messages,
            ]);
        $this->failIfError($res);

        $text = collect($res->json('content', []))->where('type', 'text')->pluck('text')->implode('');

        return [
            'text' => $text,
            'input_tokens' => (int) $res->json('usage.input_tokens'),
            'output_tokens' => (int) $res->json('usage.output_tokens'),
        ];
    }

    private function gemini(string $system, array $messages, int $maxTokens, bool $json): array
    {
        $config = ['maxOutputTokens' => $maxTokens + 2048]; // newer models also spend tokens on "thinking"
        if ($json) {
            $config['responseMimeType'] = 'application/json';
        }

        $res = $this->http()
            ->withHeaders(['x-goog-api-key' => $this->apiKey])
            ->post('https://generativelanguage.googleapis.com/v1beta/models/' . rawurlencode($this->model) . ':generateContent', [
                'systemInstruction' => ['parts' => [['text' => $system]]],
                'contents' => array_map(fn ($m) => [
                    'role' => $m['role'] === 'assistant' ? 'model' : 'user',
                    'parts' => [['text' => $m['content']]],
                ], $messages),
                'generationConfig' => $config,
            ]);
        $this->failIfError($res);

        $text = collect($res->json('candidates.0.content.parts', []))->pluck('text')->filter()->implode('');
        if ($text === '' && $res->json('promptFeedback.blockReason')) {
            throw new AiException('Google Gemini declined this request (' . $res->json('promptFeedback.blockReason') . ').');
        }

        return [
            'text' => $text,
            'input_tokens' => (int) $res->json('usageMetadata.promptTokenCount'),
            'output_tokens' => (int) $res->json('usageMetadata.candidatesTokenCount'),
        ];
    }

    private function failIfError(Response $res): void
    {
        if ($res->successful()) {
            return;
        }

        $detail = $res->json('error.message') ?? $res->json('error.0.message') ?? $res->json('message');
        $label = self::label($this->provider);

        $message = match (true) {
            in_array($res->status(), [401, 403], true) => "{$label} rejected the API key",
            $res->status() === 404 => "{$label} doesn't know the model \"{$this->model}\"",
            $res->status() === 429 => "{$label} rate limit or quota reached",
            default => "{$label} returned an error ({$res->status()})",
        };

        throw new AiException($message . ($detail ? ': ' . \Illuminate\Support\Str::limit((string) $detail, 200) : '.'));
    }

    /** Pull a JSON object out of a model reply (tolerates ```json fences and text around it). */
    public static function decodeJson(string $text): ?array
    {
        $text = trim($text);
        $start = strpos($text, '{');
        $end = strrpos($text, '}');
        if ($start === false || $end === false || $end < $start) {
            return null;
        }
        $data = json_decode(substr($text, $start, $end - $start + 1), true);

        return is_array($data) ? $data : null;
    }
}
