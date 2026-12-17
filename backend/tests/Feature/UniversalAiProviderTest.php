<?php

namespace Tests\Feature;

use App\Exceptions\AiServiceException;
use App\Services\Ai\UniversalAiProvider;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class UniversalAiProviderTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.provider' => 'auto',
            'ai.api_key' => '',
            'ai.model' => 'gemini-3.5-flash-lite',
            'ai.fallback_models' => ['gemini-3.1-flash-lite'],
            'ai.base_url' => 'https://generativelanguage.googleapis.com/v1beta',
            'ai.ca_bundle' => null,
        ]);
    }

    public function test_auto_detects_and_routes_gemini_key(): void
    {
        Http::fake([
            'https://generativelanguage.googleapis.com/v1beta/models/*:generateContent' => Http::response([
                'candidates' => [['content' => ['parts' => [['text' => '{"ok":true}']]]]],
            ], 200),
        ]);

        $router = new UniversalAiProvider;
        $res = $router->generateJson('system', 'user', ['api_key' => 'AIzaSyFakeGeminiKey123456']);

        $this->assertSame('gemini', $res['provider']);
        $this->assertTrue($res['data']['ok']);
        Http::assertSent(fn (HttpClientRequest $req) => $req->hasHeader('x-goog-api-key', 'AIzaSyFakeGeminiKey123456'));
    }

    public function test_auto_detects_and_routes_openai_key(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'model' => 'gpt-4o-mini',
                'choices' => [['message' => ['content' => '{"ok":true}']]],
                'usage' => ['prompt_tokens' => 12, 'completion_tokens' => 8, 'total_tokens' => 20],
            ], 200),
        ]);

        $router = new UniversalAiProvider;
        $res = $router->generateJson('system', 'user', ['api_key' => 'sk-proj-FakeOpenAiKey123456']);

        $this->assertSame('openai', $res['provider']);
        $this->assertSame('gpt-4o-mini', $res['model']);
        $this->assertTrue($res['data']['ok']);
        Http::assertSent(fn (HttpClientRequest $req) => $req->hasHeader('Authorization', 'Bearer sk-proj-FakeOpenAiKey123456'));
    }

    public function test_auto_detects_and_routes_anthropic_claude_key(): void
    {
        Http::fake([
            'https://api.anthropic.com/v1/messages' => Http::response([
                'content' => [['type' => 'text', 'text' => '{"ok":true}']],
                'usage' => ['input_tokens' => 15, 'output_tokens' => 7],
            ], 200),
        ]);

        $router = new UniversalAiProvider;
        $res = $router->generateJson('system', 'user', ['api_key' => 'sk-ant-api03-FakeClaudeKey']);

        $this->assertSame('anthropic', $res['provider']);
        $this->assertTrue($res['data']['ok']);
        Http::assertSent(fn (HttpClientRequest $req) => $req->hasHeader('x-api-key', 'sk-ant-api03-FakeClaudeKey')
            && $req->hasHeader('anthropic-version', '2023-06-01'));
    }

    public function test_auto_detects_groq_and_openrouter_keys(): void
    {
        Http::fake([
            'https://api.groq.com/openai/v1/chat/completions' => Http::response([
                'model' => 'llama-3.3-70b-versatile',
                'choices' => [['message' => ['content' => '{"ok":true}']]],
            ], 200),
            'https://openrouter.ai/api/v1/chat/completions' => Http::response([
                'model' => 'openai/gpt-4o-mini',
                'choices' => [['message' => ['content' => '{"ok":true}']]],
            ], 200),
        ]);

        $router = new UniversalAiProvider;

        $groq = $router->generateJson('system', 'user', ['api_key' => 'gsk_FakeGroqKey123']);
        $this->assertSame('groq', $groq['provider']);

        $openrouter = $router->generateJson('system', 'user', ['api_key' => 'sk-or-v1-FakeOpenRouterKey']);
        $this->assertSame('openrouter', $openrouter['provider']);
    }

    public function test_probes_deepseek_when_openai_rejects_generic_sk_key(): void
    {
        Http::fake([
            'https://api.openai.com/v1/chat/completions' => Http::response([
                'error' => ['message' => 'Incorrect API key'],
            ], 401),
            'https://api.deepseek.com/v1/chat/completions' => Http::response([
                'model' => 'deepseek-chat',
                'choices' => [['message' => ['content' => '{"ok":true}']]],
            ], 200),
        ]);

        $router = new UniversalAiProvider;
        // Mixed-case sk- key tries OpenAI first, then automatically probes DeepSeek on 401
        $res = $router->generateJson('system', 'user', ['api_key' => 'sk-GenericMixedCaseKey123456']);

        $this->assertSame('deepseek', $res['provider']);
        $this->assertTrue($res['data']['ok']);
    }

    public function test_retries_without_response_format_when_gateway_rejects_json_object(): void
    {
        $attempts = 0;

        Http::fake(function (HttpClientRequest $request) use (&$attempts) {
            $attempts++;
            $body = $request->data();
            if (isset($body['response_format'])) {
                return Http::response([
                    'error' => ['message' => 'response_format json_object is not supported'],
                ], 400);
            }

            return Http::response([
                'model' => 'custom-model',
                'choices' => [['message' => ['content' => "```json\n{\"ok\": true}\n```"]]],
            ], 200);
        });

        $router = new UniversalAiProvider;
        $res = $router->generateJson('system', 'user', [
            'api_key' => 'sk-proj-TestKey',
        ]);

        $this->assertSame(2, $attempts);
        $this->assertTrue($res['data']['ok']);
    }

    public function test_custom_openai_compatible_base_url_discovers_model_and_blocks_ssrf_metadata(): void
    {
        Http::fake([
            'https://llm.example.com/v1/models' => Http::response([
                'data' => [['id' => 'qwen2.5-14b-instruct']],
            ], 200),
            'https://llm.example.com/v1/chat/completions' => Http::response([
                'model' => 'qwen2.5-14b-instruct',
                'choices' => [['message' => ['content' => '{"ok":true}']]],
            ], 200),
        ]);

        $router = new UniversalAiProvider;
        $res = $router->generateJson('system', 'user', [
            'api_key' => 'my-custom-token',
            'base_url' => 'https://llm.example.com/v1',
        ]);

        $this->assertSame('custom', $res['provider']);
        $this->assertSame('qwen2.5-14b-instruct', $res['model']);

        // SSRF metadata endpoint must be rejected
        try {
            $router->generateJson('system', 'user', [
                'api_key' => 'x',
                'base_url' => 'http://169.254.169.254/latest/meta-data',
            ]);
            $this->fail('Expected AiServiceException for SSRF metadata base_url.');
        } catch (AiServiceException $e) {
            $this->assertSame(422, $e->statusCode);
        }
    }
}
