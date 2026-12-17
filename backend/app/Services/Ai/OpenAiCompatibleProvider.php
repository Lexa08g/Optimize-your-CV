<?php

namespace App\Services\Ai;

use App\Exceptions\AiServiceException;
use App\Services\Ai\Concerns\ResolvesAiHttp;
use App\Services\Ai\Contracts\AiProviderInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class OpenAiCompatibleProvider implements AiProviderInterface
{
    use ResolvesAiHttp;

    /**
     * Preset endpoints and automatic model fallback chains for OpenAI-compatible providers.
     *
     * @var array<string, array{label: string, base_url: string, models: array<int, string>, json_object: bool, pdf_file: bool}>
     */
    public const PRESETS = [
        'openai' => [
            'label' => 'OpenAI',
            'base_url' => 'https://api.openai.com/v1',
            'models' => ['gpt-4o-mini', 'gpt-4.1-mini', 'gpt-4o'],
            'json_object' => true,
            'pdf_file' => true,
        ],
        'openrouter' => [
            'label' => 'OpenRouter',
            'base_url' => 'https://openrouter.ai/api/v1',
            'models' => ['openai/gpt-4o-mini', 'google/gemini-2.5-flash', 'openrouter/auto'],
            'json_object' => true,
            'pdf_file' => false,
        ],
        'groq' => [
            'label' => 'Groq',
            'base_url' => 'https://api.groq.com/openai/v1',
            'models' => ['llama-3.3-70b-versatile', 'llama-3.1-8b-instant'],
            'json_object' => true,
            'pdf_file' => false,
        ],
        'deepseek' => [
            'label' => 'DeepSeek',
            'base_url' => 'https://api.deepseek.com/v1',
            'models' => ['deepseek-chat'],
            'json_object' => true,
            'pdf_file' => false,
        ],
        'mistral' => [
            'label' => 'Mistral AI',
            'base_url' => 'https://api.mistral.ai/v1',
            'models' => ['mistral-small-latest', 'open-mistral-nemo'],
            'json_object' => true,
            'pdf_file' => false,
        ],
        'xai' => [
            'label' => 'xAI (Grok)',
            'base_url' => 'https://api.x.ai/v1',
            'models' => ['grok-3-mini', 'grok-2-latest'],
            'json_object' => true,
            'pdf_file' => false,
        ],
        'perplexity' => [
            'label' => 'Perplexity',
            'base_url' => 'https://api.perplexity.ai',
            'models' => ['sonar'],
            'json_object' => false,
            'pdf_file' => false,
        ],
        'cerebras' => [
            'label' => 'Cerebras',
            'base_url' => 'https://api.cerebras.ai/v1',
            'models' => ['llama-3.3-70b', 'llama3.1-8b'],
            'json_object' => true,
            'pdf_file' => false,
        ],
        'together' => [
            'label' => 'Together AI',
            'base_url' => 'https://api.together.xyz/v1',
            'models' => ['meta-llama/Llama-3.3-70B-Instruct-Turbo', 'Qwen/Qwen2.5-72B-Instruct-Turbo'],
            'json_object' => true,
            'pdf_file' => false,
        ],
        'fireworks' => [
            'label' => 'Fireworks AI',
            'base_url' => 'https://api.fireworks.ai/inference/v1',
            'models' => ['accounts/fireworks/models/llama-v3p3-70b-instruct'],
            'json_object' => true,
            'pdf_file' => false,
        ],
        'huggingface' => [
            'label' => 'Hugging Face',
            'base_url' => 'https://router.huggingface.co/v1',
            'models' => ['Qwen/Qwen2.5-72B-Instruct', 'meta-llama/Llama-3.3-70B-Instruct'],
            'json_object' => false,
            'pdf_file' => false,
        ],
    ];

    public function generateJson(string $systemPrompt, string $userPrompt, array $options = []): array
    {
        if (! app()->runningUnitTests() && function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $providerKey = strtolower(trim((string) ($options['provider'] ?? 'openai')));
        $preset = self::PRESETS[$providerKey] ?? null;

        $customBaseUrl = trim((string) ($options['base_url'] ?? ''));
        $baseUrl = $customBaseUrl !== ''
            ? $this->validateSafeBaseUrl($customBaseUrl)
            : ($preset['base_url'] ?? null);

        if ($baseUrl === null || $baseUrl === '') {
            throw new AiServiceException('Base URL dibutuhkan untuk provider kustom OpenAI-compatible.', 422);
        }

        $apiKey = trim((string) ($options['api_key'] ?? ''));
        if ($apiKey === '' && $providerKey !== 'custom') {
            throw new AiServiceException('API key AI belum diisi.', 400);
        }

        if (! empty($options['inline_file']) && ! ($preset['pdf_file'] ?? false)) {
            $label = $preset['label'] ?? 'Provider AI ini';
            throw new AiServiceException(
                "{$label} tidak mendukung pembacaan file PDF gambar secara langsung. Gunakan file PDF berbasis teks/DOCX atau lengkapi data CV secara manual.",
                422
            );
        }

        $cacheKey = "ai_working_model:{$providerKey}";
        $requestedModel = trim((string) ($options['model'] ?? ''));
        $cachedModel = (! app()->runningUnitTests() && $requestedModel === '' && $providerKey !== 'custom')
            ? trim((string) Cache::get($cacheKey, ''))
            : '';

        $models = array_values(array_unique(array_filter([
            $cachedModel,
            $requestedModel,
            ...($preset['models'] ?? []),
        ])));

        if (empty($models)) {
            $discovered = $this->discoverFirstModel($baseUrl, $apiKey);
            $models = [$discovered ?: 'gpt-4o-mini'];
        }

        $useJsonObject = $preset['json_object'] ?? true;
        $label = $preset['label'] ?? 'Custom AI';
        $lastException = null;

        foreach ($models as $index => $model) {
            try {
                $result = $this->requestModel(
                    providerKey: $providerKey,
                    providerLabel: $label,
                    baseUrl: $baseUrl,
                    model: $model,
                    apiKey: $apiKey,
                    systemPrompt: $systemPrompt,
                    userPrompt: $userPrompt,
                    options: $options,
                    useJsonObject: $useJsonObject
                );
                if (! app()->runningUnitTests() && $requestedModel === '' && $providerKey !== 'custom') {
                    Cache::put($cacheKey, $model, now()->addMinutes(15));
                }

                return $result;
            } catch (AiServiceException $e) {
                $lastException = $e;
                $canFallback = in_array($e->statusCode, [404, 429, 500, 502, 503, 504], true);
                if (! $canFallback) {
                    throw $e;
                }
                if (! app()->runningUnitTests() && $cachedModel !== '' && $model === $cachedModel) {
                    Cache::forget($cacheKey);
                }
                if ($index < count($models) - 1 && $e->statusCode !== 404) {
                    $this->shortBackoff();
                }
            }
        }

        throw $lastException ?? new AiServiceException("Layanan {$label} sedang tidak tersedia.", 503);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function requestModel(
        string $providerKey,
        string $providerLabel,
        string $baseUrl,
        string $model,
        string $apiKey,
        string $systemPrompt,
        string $userPrompt,
        array $options,
        bool $useJsonObject
    ): array {
        $timeout = min(max((int) config('ai.timeout', 35), 10), 60);

        $userContent = $userPrompt."\n\nBalas HANYA dengan objek JSON valid.";
        if (! empty($options['inline_file']['data_base64']) && ! empty($options['inline_file']['mime_type'])) {
            $mime = $options['inline_file']['mime_type'];
            $b64 = $options['inline_file']['data_base64'];
            $userContent = [
                [
                    'type' => 'file',
                    'file' => [
                        'filename' => 'cv.pdf',
                        'file_data' => "data:{$mime};base64,{$b64}",
                    ],
                ],
                [
                    'type' => 'text',
                    'text' => $userPrompt."\n\nBalas HANYA dengan objek JSON valid.",
                ],
            ];
        }

        $payload = [
            'model' => $model,
            'temperature' => (float) ($options['temperature'] ?? 0.2),
            'max_tokens' => (int) ($options['max_tokens'] ?? 2400),
            'messages' => [
                ['role' => 'system', 'content' => $systemPrompt],
                ['role' => 'user', 'content' => $userContent],
            ],
        ];

        if ($useJsonObject) {
            $payload['response_format'] = ['type' => 'json_object'];
        }

        $headers = [
            'Content-Type' => 'application/json',
        ];
        if ($apiKey !== '') {
            $headers['Authorization'] = "Bearer {$apiKey}";
        }
        if ($providerKey === 'openrouter') {
            $headers['HTTP-Referer'] = (string) config('app.url', 'http://localhost:5173');
            $headers['X-Title'] = 'CVMatch';
        }

        $endpoint = str_ends_with($baseUrl, '/chat/completions')
            ? $baseUrl
            : "{$baseUrl}/chat/completions";

        $request = Http::timeout($timeout)
            ->connectTimeout(10)
            ->withHeaders($headers);

        $caBundle = $this->resolveCaBundle();
        if ($caBundle !== null) {
            $request = $request->withOptions(['verify' => $caBundle]);
        }

        $startedAt = microtime(true);

        try {
            $response = $request->post($endpoint, $payload);
        } catch (\Throwable $e) {
            throw new AiServiceException(
                "Gagal terhubung ke {$providerLabel} (timeout atau gangguan jaringan).",
                504,
                false,
                $e
            );
        }

        // Some OpenAI-compatible gateways reject response_format: json_object -> retry once without it
        if ($useJsonObject && in_array($response->status(), [400, 422], true)) {
            $errMsg = strtolower((string) data_get($response->json(), 'error.message', ''));
            if (str_contains($errMsg, 'response_format') || str_contains($errMsg, 'json_object')) {
                unset($payload['response_format']);
                $response = $request->post($endpoint, $payload);
            }
        }

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
        $status = $response->status();

        if ($status === 429) {
            throw new AiServiceException(
                "Batas permintaan {$providerLabel} sedang tercapai (HTTP 429). Tunggu beberapa saat lalu coba lagi.",
                429,
                true
            );
        }

        if ($status === 503) {
            throw new AiServiceException("Server {$providerLabel} sedang sibuk sementara (HTTP 503).", 503);
        }

        if ($status === 401 || $status === 403) {
            throw new AiServiceException(
                "API key {$providerLabel} tidak valid atau ditolak. Periksa kembali API key Anda.",
                401
            );
        }

        if ($status === 404) {
            throw new AiServiceException("Model {$providerLabel} ({$model}) tidak tersedia.", 404);
        }

        if (! $response->successful()) {
            $providerMsg = (string) data_get($response->json(), 'error.message', 'Unknown provider error');
            throw new AiServiceException(
                "Layanan AI ({$providerLabel}) mengembalikan error (HTTP {$status}): ".mb_substr($providerMsg, 0, 180),
                $status >= 500 ? $status : 502
            );
        }

        $jsonBody = $response->json();
        $rawText = (string) data_get($jsonBody, 'choices.0.message.content', '');

        if (trim($rawText) === '') {
            throw new AiServiceException("Respons dari {$providerLabel} kosong. Silakan ulangi permintaan.", 502);
        }

        $decoded = $this->decodeStructuredJson($rawText);

        return [
            'data' => $decoded,
            'provider' => $providerKey,
            'model' => (string) ($jsonBody['model'] ?? $model),
            'prompt_tokens' => data_get($jsonBody, 'usage.prompt_tokens'),
            'completion_tokens' => data_get($jsonBody, 'usage.completion_tokens'),
            'total_tokens' => data_get($jsonBody, 'usage.total_tokens'),
            'latency_ms' => $latencyMs,
        ];
    }

    private function discoverFirstModel(string $baseUrl, string $apiKey): ?string
    {
        try {
            $headers = [];
            if ($apiKey !== '') {
                $headers['Authorization'] = "Bearer {$apiKey}";
            }

            $request = Http::timeout(8)->connectTimeout(5)->withHeaders($headers);
            $caBundle = $this->resolveCaBundle();
            if ($caBundle !== null) {
                $request = $request->withOptions(['verify' => $caBundle]);
            }

            $res = $request->get(rtrim($baseUrl, '/').'/models');
            if ($res->successful()) {
                $firstId = data_get($res->json(), 'data.0.id');
                if (is_string($firstId) && trim($firstId) !== '') {
                    return trim($firstId);
                }
            }
        } catch (\Throwable) {
            // Fall back to default model identifier
        }

        return null;
    }
}
