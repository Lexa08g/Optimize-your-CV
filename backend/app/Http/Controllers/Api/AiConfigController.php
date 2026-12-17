<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Ai\AiCvService;
use App\Services\Ai\UniversalAiProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiConfigController extends Controller
{
    public function __construct(
        private readonly AiCvService $aiCvService
    ) {}

    public function status(): JsonResponse
    {
        return response()->json([
            'data' => [
                'has_server_key' => trim((string) config('ai.api_key', '')) !== '',
                'supported_providers' => UniversalAiProvider::supportedProviders(),
            ],
        ]);
    }

    public function verifyKey(Request $request): JsonResponse
    {
        $apiKey = $request->header('X-Ai-Api-Key')
            ?: $request->header('X-Gemini-Api-Key')
            ?: $request->input('api_key');
        $provider = $request->header('X-Ai-Provider') ?: $request->input('provider');
        $baseUrl = $request->header('X-Ai-Base-Url') ?: $request->input('base_url');

        $result = $this->aiCvService->verifyKey(
            apiKey: is_string($apiKey) && trim($apiKey) !== '' ? trim($apiKey) : null,
            provider: is_string($provider) && trim($provider) !== '' ? trim($provider) : null,
            baseUrl: is_string($baseUrl) && trim($baseUrl) !== '' ? trim($baseUrl) : null
        );

        return response()->json([
            'message' => "API key valid dan terhubung ke {$result['provider_label']}.",
            'data' => $result,
        ]);
    }
}
