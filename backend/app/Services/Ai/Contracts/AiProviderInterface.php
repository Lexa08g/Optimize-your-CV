<?php

namespace App\Services\Ai\Contracts;

interface AiProviderInterface
{
    /**
     * Send a prompt to the resolved LLM provider and return validated structured JSON data + telemetry.
     *
     * @param  array{
     *   api_key?: ?string,
     *   provider?: ?string,
     *   base_url?: ?string,
     *   model?: ?string,
     *   temperature?: float,
     *   max_tokens?: int,
     *   inline_file?: array{mime_type: string, data_base64: string}
     * }  $options
     * @return array{
     *   data: array<string, mixed>,
     *   provider: string,
     *   model: string,
     *   prompt_tokens: ?int,
     *   completion_tokens: ?int,
     *   total_tokens: ?int,
     *   latency_ms: int
     * }
     */
    public function generateJson(string $systemPrompt, string $userPrompt, array $options = []): array;
}
