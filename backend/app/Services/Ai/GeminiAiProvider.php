<?php

namespace App\Services\Ai;

use App\Exceptions\AiServiceException;
use App\Services\Ai\Concerns\ResolvesAiHttp;
use App\Services\Ai\Contracts\AiProviderInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

class GeminiAiProvider implements AiProviderInterface
{
    use ResolvesAiHttp;

    private const WORKING_MODEL_CACHE_KEY = 'ai_working_model:gemini';

    public function generateJson(string $systemPrompt, string $userPrompt, array $options = []): array
    {
        if (! app()->runningUnitTests() && function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $apiKey = trim((string) ($options['api_key'] ?? ''));
        if ($apiKey === '') {
            $apiKey = trim((string) config('ai.api_key', ''));
        }

        if ($apiKey === '') {
            throw new AiServiceException(
                'API key AI belum diisi. Klik tombol "API Key" di sidebar untuk memasukkan API key Anda.',
                400
            );
        }

        $requestedModel = trim((string) ($options['model'] ?? ''));
        $cachedModel = (! app()->runningUnitTests() && $requestedModel === '')
            ? trim((string) Cache::get(self::WORKING_MODEL_CACHE_KEY, ''))
            : '';

        $primaryModel = $requestedModel !== ''
            ? $requestedModel
            : (string) config('ai.model', 'gemini-3.1-flash-lite');
        $fallbackModels = config('ai.fallback_models', []);
        $models = array_values(array_unique(array_filter([
            $cachedModel,
            $primaryModel,
            ...(is_array($fallbackModels) ? $fallbackModels : []),
        ])));

        $lastException = null;

        foreach ($models as $index => $model) {
            try {
                $result = $this->requestModel($model, $apiKey, $systemPrompt, $userPrompt, $options);
                if (! app()->runningUnitTests() && $requestedModel === '') {
                    Cache::put(self::WORKING_MODEL_CACHE_KEY, $model, now()->addMinutes(15));
                }

                return $result;
            } catch (AiServiceException $e) {
                $lastException = $e;

                $canFallback = in_array($e->statusCode, [404, 429, 500, 502, 503, 504], true);
                if (! $canFallback) {
                    throw $e;
                }

                // Clear cached model if it stopped working
                if (! app()->runningUnitTests() && $cachedModel !== '' && $model === $cachedModel) {
                    Cache::forget(self::WORKING_MODEL_CACHE_KEY);
                }

                if ($index < count($models) - 1) {
                    // Skip backoff on 404 (invalid model name) for instant fallback
                    if ($e->statusCode !== 404) {
                        $this->shortBackoff();
                    }

                    continue;
                }
            }
        }

        if ($lastException && $lastException->statusCode === 503) {
            $this->shortBackoff(1_000_000);

            try {
                return $this->requestModel($primaryModel, $apiKey, $systemPrompt, $userPrompt, $options);
            } catch (AiServiceException $retryException) {
                throw $retryException;
            }
        }

        throw $lastException ?? new AiServiceException('Layanan AI Gemini sedang tidak tersedia. Coba lagi beberapa saat.', 503);
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function requestModel(
        string $model,
        string $apiKey,
        string $systemPrompt,
        string $userPrompt,
        array $options = []
    ): array {
        $customBaseUrl = trim((string) ($options['base_url'] ?? ''));
        $baseUrl = $customBaseUrl !== ''
            ? $this->validateSafeBaseUrl($customBaseUrl)
            : rtrim((string) config('ai.base_url', 'https://generativelanguage.googleapis.com/v1beta'), '/');
        $timeout = min(max((int) config('ai.timeout', 25), 10), 45);

        $parts = [];
        if (! empty($options['inline_file']['data_base64']) && ! empty($options['inline_file']['mime_type'])) {
            $parts[] = [
                'inline_data' => [
                    'mime_type' => $options['inline_file']['mime_type'],
                    'data' => $options['inline_file']['data_base64'],
                ],
            ];
        }
        $parts[] = ['text' => $userPrompt];

        $generationConfig = [
            'responseMimeType' => 'application/json',
            'temperature' => (float) ($options['temperature'] ?? 0.2),
            'maxOutputTokens' => (int) ($options['max_tokens'] ?? 2400),
        ];

        // Keep thinking minimal on Gemini 3.x / flash-lite models so responses stay fast (~1-4s) with 0 wasted thinking tokens
        $lowerModel = strtolower($model);
        if (str_contains($lowerModel, 'gemini-3') || str_contains($lowerModel, 'flash-lite-latest')) {
            $generationConfig['thinkingConfig'] = ['thinkingLevel' => 'MINIMAL'];
        } elseif (str_contains($lowerModel, '2.5')) {
            $generationConfig['thinkingConfig'] = ['thinkingBudget' => 0];
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [
                [
                    'role' => 'user',
                    'parts' => $parts,
                ],
            ],
            'generationConfig' => $generationConfig,
        ];

        $request = Http::timeout($timeout)
            ->connectTimeout(10)
            ->withHeaders([
                'x-goog-api-key' => $apiKey,
                'Content-Type' => 'application/json',
            ]);

        $caBundle = $this->resolveCaBundle();
        if ($caBundle !== null) {
            $request = $request->withOptions(['verify' => $caBundle]);
        }

        $startedAt = microtime(true);

        try {
            $response = $request->post("{$baseUrl}/models/{$model}:generateContent", $payload);
        } catch (\Throwable $e) {
            throw new AiServiceException(
                'Gagal terhubung ke layanan AI Gemini (timeout atau gangguan jaringan). Silakan coba lagi.',
                504,
                false,
                $e
            );
        }

        // If a specific model rejects thinkingConfig, retry once cleanly without it
        if ($response->status() === 400 && isset($payload['generationConfig']['thinkingConfig'])) {
            $errMsg = strtolower((string) data_get($response->json(), 'error.message', ''));
            if (str_contains($errMsg, 'thinking') || str_contains($errMsg, 'invalid argument')) {
                unset($payload['generationConfig']['thinkingConfig']);
                $response = $request->post("{$baseUrl}/models/{$model}:generateContent", $payload);
            }
        }

        $latencyMs = (int) round((microtime(true) - $startedAt) * 1000);
        $status = $response->status();

        if ($status === 429) {
            throw new AiServiceException(
                'Batas permintaan Gemini API sedang tercapai (HTTP 429). Tunggu beberapa saat lalu coba lagi.',
                429,
                true
            );
        }

        if ($status === 503) {
            throw new AiServiceException(
                'Server AI Gemini sedang sibuk sementara (HTTP 503). Tunggu beberapa detik lalu coba lagi.',
                503
            );
        }

        if ($status === 400 || $status === 401 || $status === 403) {
            $providerMsg = (string) data_get($response->json(), 'error.message', '');
            if (str_contains(strtolower($providerMsg), 'api key') || $status === 401 || $status === 403) {
                throw new AiServiceException(
                    'API key Gemini tidak valid atau ditolak. Periksa kembali API key Anda.',
                    401
                );
            }
        }

        if ($status === 404) {
            throw new AiServiceException("Model Gemini ({$model}) tidak tersedia.", 404);
        }

        if (! $response->successful()) {
            $providerMsg = (string) data_get($response->json(), 'error.message', 'Unknown provider error');
            throw new AiServiceException(
                "Layanan AI mengembalikan error (HTTP {$status}): ".mb_substr($providerMsg, 0, 180),
                $status >= 500 ? $status : 502
            );
        }

        $jsonBody = $response->json();
        $rawText = (string) data_get($jsonBody, 'candidates.0.content.parts.0.text', '');

        if (trim($rawText) === '') {
            throw new AiServiceException('Respons dari layanan AI kosong. Silakan ulangi permintaan.', 502);
        }

        $decoded = $this->decodeStructuredJson($rawText);

        return [
            'data' => $decoded,
            'provider' => 'gemini',
            'model' => $model,
            'prompt_tokens' => data_get($jsonBody, 'usageMetadata.promptTokenCount'),
            'completion_tokens' => data_get($jsonBody, 'usageMetadata.candidatesTokenCount'),
            'total_tokens' => data_get($jsonBody, 'usageMetadata.totalTokenCount'),
            'latency_ms' => $latencyMs,
        ];
    }
}
