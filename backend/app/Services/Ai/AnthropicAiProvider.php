<?php

namespace App\Services\Ai;

use App\Exceptions\AiServiceException;
use App\Services\Ai\Concerns\ResolvesAiHttp;
use App\Services\Ai\Contracts\AiProviderInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class AnthropicAiProvider implements AiProviderInterface
{
    use ResolvesAiHttp;

    private const DEFAULT_BASE_URL = 'https://api.anthropic.com/v1';

    private const DEFAULT_MODELS = [
        'claude-haiku-4-5',
        'claude-3-5-haiku-latest',
        'claude-sonnet-4-5',
        'claude-3-5-sonnet-latest',
    ];

    public function generateJson(string $systemPrompt, string $userPrompt, array $options = []): array
    {
        if (! app()->runningUnitTests() && function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $apiKey = trim((string) ($options['api_key'] ?? ''));
        if ($apiKey === '') {
            throw new AiServiceException('API key Anthropic belum diisi.', 400);
        }

        $cacheKey = 'ai_working_model:anthropic';
        $requestedModel = trim((string) ($options['model'] ?? ''));
        $cachedModel = (! app()->runningUnitTests() && $requestedModel === '')
            ? trim((string) Cache::get($cacheKey, ''))
            : '';

        $models = array_values(array_unique(array_filter([
            $cachedModel,
            $requestedModel,
            ...self::DEFAULT_MODELS,
        ])));

        $baseUrl = rtrim((string) ($options['base_url'] ?? self::DEFAULT_BASE_URL), '/');
        $lastException = null;

        foreach ($models as $index => $model) {
            try {
                $result = $this->requestModel($baseUrl, $model, $apiKey, $systemPrompt, $userPrompt, $options);
                if (! app()->runningUnitTests() && $requestedModel === '') {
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

        throw $lastException ?? new AiServiceException('Layanan Anthropic Claude sedang tidak tersedia.', 503);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function requestModel(
        string $baseUrl,
        string $model,
        string $apiKey,
        string $systemPrompt,
        string $userPrompt,
        array $options
    ): array {
        $timeout = min(max((int) config('ai.timeout', 35), 10), 60);

        $contentBlocks = [];
        if (! empty($options['inline_file']['data_base64']) && ! empty($options['inline_file']['mime_type'])) {
            $contentBlocks[] = [
                'type' => 'document',
                'source' => [
                    'type' => 'base64',
                    'media_type' => $options['inline_file']['mime_type'],
                    'data' => $options['inline_file']['data_base64'],
                ],
            ];
        }
        $contentBlocks[] = [
            'type' => 'text',
            'text' => $userPrompt."\n\nBalas HANYA dengan objek JSON valid tanpa teks tambahan di luar JSON.",
        ];

        $payload = [
            'model' => $model,
            'max_tokens' => (int) ($options['max_tokens'] ?? 2400),
            'temperature' => (float) ($options['temperature'] ?? 0.2),
            'system' => $systemPrompt,
            'messages' => [
                [
                    'role' => 'user',
                    'content' => $contentBlocks,
                ],
            ],
        ];

        $request = Http::timeout($timeout)
            ->connectTimeout(10)
            ->withHeaders([
                'x-api-key' => $apiKey,
                'anthropic-version' => '2023-06-01',
                'Content-Type' => 'application/json',
            ]);

        $caBundle = $this->resolveCaBundle();
        if ($caBundle !== null) {
            $request = $request->withOptions(['verify' => $caBundle]);
        }

        $startedAt = microtime(true);

        try {
            $response = $request->post("{$baseUrl}/messages", $payload);
        } catch (\Throwable $e) {
            throw new AiServiceException(
                'Gagal terhubung ke Anthropic Claude (timeout atau gangguan jaringan).',
                504,
                false,
                $e
            );
        }

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
        $status = $response->status();

        if ($status === 429) {
            throw new AiServiceException(
                'Batas permintaan Anthropic API sedang tercapai (HTTP 429). Tunggu beberapa saat lalu coba lagi.',
                429,
                true
            );
        }

        if ($status === 529 || $status === 503) {
            throw new AiServiceException('Server Anthropic sedang sibuk sementara. Coba lagi beberapa detik.', 503);
        }

        if ($status === 401 || $status === 403) {
            throw new AiServiceException('API key Anthropic tidak valid atau ditolak. Periksa kembali API key Anda.', 401);
        }

        if ($status === 404) {
            throw new AiServiceException("Model Anthropic ({$model}) tidak tersedia.", 404);
        }

        if (! $response->successful()) {
            $providerMsg = (string) data_get($response->json(), 'error.message', 'Unknown provider error');
            throw new AiServiceException(
                "Layanan AI (Anthropic) mengembalikan error (HTTP {$status}): ".mb_substr($providerMsg, 0, 180),
                $status >= 500 ? $status : 502
            );
        }

        $jsonBody = $response->json();
        $rawText = '';
        foreach ($jsonBody['content'] ?? [] as $block) {
            if (is_array($block) && ($block['type'] ?? '') === 'text') {
                $rawText .= (string) ($block['text'] ?? '');
            }
        }

        if (trim($rawText) === '') {
            throw new AiServiceException('Respons dari Anthropic kosong. Silakan ulangi permintaan.', 502);
        }

        $decoded = $this->decodeStructuredJson($rawText);
        $promptTokens = data_get($jsonBody, 'usage.input_tokens');
        $completionTokens = data_get($jsonBody, 'usage.output_tokens');

        return [
            'data' => $decoded,
            'provider' => 'anthropic',
            'model' => $model,
            'prompt_tokens' => is_numeric($promptTokens) ? (int) $promptTokens : null,
            'completion_tokens' => is_numeric($completionTokens) ? (int) $completionTokens : null,
            'total_tokens' => (is_numeric($promptTokens) && is_numeric($completionTokens))
                ? (int) $promptTokens + (int) $completionTokens
                : null,
            'latency_ms' => $latencyMs,
        ];
    }
}
