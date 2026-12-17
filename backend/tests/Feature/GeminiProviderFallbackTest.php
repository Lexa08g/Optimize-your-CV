<?php

namespace Tests\Feature;

use App\Exceptions\AiServiceException;
use App\Services\Ai\GeminiAiProvider;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class GeminiProviderFallbackTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.api_key' => 'test-key-value',
            'ai.model' => 'gemini-3.5-flash-lite',
            'ai.fallback_models' => ['gemini-3.1-flash-lite', 'gemini-flash-lite-latest'],
            'ai.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'ai.ca_bundle' => null,
        ]);
    }

    public function test_throws_400_when_neither_byok_key_nor_server_key_is_set(): void
    {
        config(['ai.api_key' => '']);

        $provider = new GeminiAiProvider;

        try {
            $provider->generateJson('system', 'user');
            $this->fail('Expected AiServiceException to be thrown.');
        } catch (AiServiceException $e) {
            $this->assertSame(400, $e->statusCode);
            $this->assertStringContainsString('API key', $e->getMessage());
        }
    }

    public function test_uses_per_request_byok_api_key_and_sets_minimal_thinking_on_gemini_3(): void
    {
        Http::fake([
            '*/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => '{"ok":true}']]]],
                ],
            ], 200),
        ]);

        $provider = new GeminiAiProvider;
        $result = $provider->generateJson('system', 'user', [
            'api_key' => 'user-custom-byok-key',
            'max_tokens' => 512,
        ]);

        $this->assertSame('gemini-3.5-flash-lite', $result['model']);
        $this->assertTrue($result['data']['ok']);

        Http::assertSent(function (HttpClientRequest $request) {
            $body = $request->data();

            return $request->hasHeader('x-goog-api-key', 'user-custom-byok-key')
                && ($body['generationConfig']['maxOutputTokens'] ?? null) === 512
                && ($body['generationConfig']['thinkingConfig']['thinkingLevel'] ?? null) === 'MINIMAL';
        });
    }

    public function test_falls_back_to_next_model_when_primary_returns_503_high_demand(): void
    {
        Http::fake([
            '*/models/gemini-3.5-flash-lite:generateContent' => Http::response([
                'error' => ['message' => 'This model is currently experiencing high demand.'],
            ], 503),
            '*/models/gemini-3.1-flash-lite:generateContent' => Http::response([
                'candidates' => [
                    ['content' => ['parts' => [['text' => '{"ok":true}']]]],
                ],
                'usageMetadata' => [
                    'promptTokenCount' => 10,
                    'candidatesTokenCount' => 5,
                    'totalTokenCount' => 15,
                ],
            ], 200),
        ]);

        $provider = new GeminiAiProvider;
        $result = $provider->generateJson('system', 'user');

        $this->assertSame('gemini-3.1-flash-lite', $result['model']);
        $this->assertTrue($result['data']['ok']);
    }

    public function test_throws_503_after_all_models_and_retry_fail(): void
    {
        Http::fake([
            '*/models/*:generateContent' => Http::response([
                'error' => ['message' => 'High demand'],
            ], 503),
        ]);

        $provider = new GeminiAiProvider;

        try {
            $provider->generateJson('system', 'user');
            $this->fail('Expected AiServiceException to be thrown.');
        } catch (AiServiceException $e) {
            $this->assertSame(503, $e->statusCode);
            $this->assertStringContainsString('HTTP 503', $e->getMessage());
        }
    }

    public function test_does_not_fallback_on_401_authentication_error(): void
    {
        Http::fake([
            '*/models/*:generateContent' => Http::response([
                'error' => ['message' => 'API key not valid'],
            ], 401),
        ]);

        $provider = new GeminiAiProvider;

        try {
            $provider->generateJson('system', 'user');
            $this->fail('Expected AiServiceException to be thrown.');
        } catch (AiServiceException $e) {
            $this->assertSame(401, $e->statusCode);
        }

        Http::assertSentCount(1);
    }
}
