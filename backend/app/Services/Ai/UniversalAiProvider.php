<?php

namespace App\Services\Ai;

use App\Exceptions\AiServiceException;
use App\Services\Ai\Contracts\AiProviderInterface;

/**
 * Routes any BYOK AI API key to the matching provider automatically without requiring model selection.
 */
class UniversalAiProvider implements AiProviderInterface
{
    /**
     * @var array<string, string>
     */
    public const PROVIDER_LABELS = [
        'auto' => 'Otomatis (deteksi dari key)',
        'gemini' => 'Google Gemini',
        'openai' => 'OpenAI',
        'anthropic' => 'Anthropic Claude',
        'deepseek' => 'DeepSeek',
        'groq' => 'Groq',
        'openrouter' => 'OpenRouter',
        'mistral' => 'Mistral AI',
        'xai' => 'xAI (Grok)',
        'perplexity' => 'Perplexity',
        'cerebras' => 'Cerebras',
        'together' => 'Together AI',
        'fireworks' => 'Fireworks AI',
        'huggingface' => 'Hugging Face',
        'custom' => 'Custom (OpenAI-Compatible)',
    ];

    public function __construct(
        private readonly GeminiAiProvider $geminiProvider = new GeminiAiProvider,
        private readonly AnthropicAiProvider $anthropicProvider = new AnthropicAiProvider,
        private readonly OpenAiCompatibleProvider $openAiProvider = new OpenAiCompatibleProvider
    ) {}

    public static function labelFor(string $provider): string
    {
        return self::PROVIDER_LABELS[strtolower($provider)] ?? ucfirst($provider);
    }

    /**
     * @return array<int, array{id: string, label: string}>
     */
    public static function supportedProviders(): array
    {
        $list = [];
        foreach (self::PROVIDER_LABELS as $id => $label) {
            $list[] = ['id' => $id, 'label' => $label];
        }

        return $list;
    }

    public function generateJson(string $systemPrompt, string $userPrompt, array $options = []): array
    {
        if (! app()->runningUnitTests() && function_exists('set_time_limit')) {
            @set_time_limit(120);
        }

        $apiKey = trim((string) ($options['api_key'] ?? ''));
        $usedServerKey = false;
        if ($apiKey === '') {
            $apiKey = trim((string) config('ai.api_key', ''));
            $usedServerKey = $apiKey !== '';
        }

        $explicitProvider = strtolower(trim((string) ($options['provider'] ?? '')));
        $customBaseUrl = trim((string) ($options['base_url'] ?? ''));

        if ($customBaseUrl === '' && $usedServerKey && $explicitProvider === '') {
            $envProvider = strtolower(trim((string) config('ai.provider', 'auto')));
            if ($envProvider !== '' && $envProvider !== 'auto') {
                $explicitProvider = $envProvider;
            }
            $envBaseUrl = trim((string) config('ai.base_url', ''));
            if ($explicitProvider === 'custom' && $envBaseUrl !== '') {
                $customBaseUrl = $envBaseUrl;
            }
        }

        // Allow empty API key only when pointing at a custom OpenAI-compatible server (e.g. local Ollama)
        if ($apiKey === '' && $customBaseUrl === '') {
            throw new AiServiceException(
                'API key AI belum diisi. Klik tombol "API Key" di sidebar untuk memasukkan API key dari provider AI Anda (Gemini, OpenAI, Claude, Groq, OpenRouter, DeepSeek, dll.).',
                400
            );
        }

        $candidates = $this->resolveProviderCandidates($apiKey, $explicitProvider, $customBaseUrl);
        $lastException = null;

        foreach ($candidates as $index => $candidate) {
            $dispatchOptions = [
                ...$options,
                'api_key' => $apiKey,
                'provider' => $candidate,
            ];
            if ($customBaseUrl !== '') {
                $dispatchOptions['base_url'] = $customBaseUrl;
            }

            try {
                return $this->dispatch($candidate, $systemPrompt, $userPrompt, $dispatchOptions);
            } catch (AiServiceException $e) {
                $lastException = $e;

                // Only probe next candidate provider when authentication failed (ambiguous key prefix)
                $shouldProbeNext = in_array($e->statusCode, [401, 403], true) && $index < count($candidates) - 1;
                if (! $shouldProbeNext) {
                    throw $e;
                }
            }
        }

        throw $lastException ?? new AiServiceException(
            'API key tidak dikenali oleh provider AI manapun. Pastikan key aktif atau pilih provider secara manual di Opsi Lanjutan.',
            401
        );
    }

    /**
     * Determine ordered provider candidate(s) from explicit choice, base URL, or API key prefix.
     *
     * @return array<int, string>
     */
    public function resolveProviderCandidates(string $apiKey, ?string $explicitProvider = null, ?string $baseUrl = null): array
    {
        $explicit = strtolower(trim((string) $explicitProvider));
        if ($explicit !== '' && $explicit !== 'auto' && array_key_exists($explicit, self::PROVIDER_LABELS)) {
            return [$explicit];
        }

        if (trim((string) $baseUrl) !== '') {
            return ['custom'];
        }

        if (str_starts_with($apiKey, 'AIza')) {
            return ['gemini'];
        }
        if (str_starts_with($apiKey, 'sk-ant-')) {
            return ['anthropic'];
        }
        if (str_starts_with($apiKey, 'sk-or-')) {
            return ['openrouter'];
        }
        if (str_starts_with($apiKey, 'gsk_')) {
            return ['groq'];
        }
        if (str_starts_with($apiKey, 'xai-')) {
            return ['xai'];
        }
        if (str_starts_with($apiKey, 'pplx-')) {
            return ['perplexity'];
        }
        if (str_starts_with($apiKey, 'csk-')) {
            return ['cerebras'];
        }
        if (str_starts_with($apiKey, 'fw_')) {
            return ['fireworks'];
        }
        if (str_starts_with($apiKey, 'hf_')) {
            return ['huggingface'];
        }
        if (str_starts_with($apiKey, 'sk-proj-') || str_starts_with($apiKey, 'sk-svcacct-') || str_starts_with($apiKey, 'sk-admin-')) {
            return ['openai'];
        }
        if (preg_match('/^sk-[0-9a-f]{32}$/', $apiKey)) {
            // DeepSeek keys are sk- + 32 lowercase hex chars; probe OpenAI if DeepSeek rejects
            return ['deepseek', 'openai'];
        }
        if (str_starts_with($apiKey, 'sk-')) {
            return ['openai', 'deepseek'];
        }
        if (preg_match('/^[0-9a-f]{64}$/i', $apiKey)) {
            return ['together', 'mistral'];
        }

        // Opaque keys (e.g. Mistral 32-char alphanumeric) -> probe common providers cleanly
        return ['mistral', 'together', 'openai', 'gemini'];
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array<string, mixed>
     */
    private function dispatch(string $provider, string $systemPrompt, string $userPrompt, array $options): array
    {
        return match ($provider) {
            'gemini' => $this->geminiProvider->generateJson($systemPrompt, $userPrompt, $options),
            'anthropic' => $this->anthropicProvider->generateJson($systemPrompt, $userPrompt, $options),
            default => $this->openAiProvider->generateJson($systemPrompt, $userPrompt, $options),
        };
    }
}
