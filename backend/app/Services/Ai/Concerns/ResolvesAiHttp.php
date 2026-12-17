<?php

namespace App\Services\Ai\Concerns;

use App\Exceptions\AiServiceException;

trait ResolvesAiHttp
{
    protected function shortBackoff(int $microseconds = 400_000): void
    {
        if (app()->runningUnitTests()) {
            return;
        }

        usleep($microseconds);
    }

    /**
     * Decode structured JSON even if a model wraps it in markdown fences or brief prose.
     *
     * @return array<string, mixed>
     */
    protected function decodeStructuredJson(string $rawText): array
    {
        $cleaned = trim($rawText);

        if (str_starts_with($cleaned, '```')) {
            $cleaned = preg_replace('/^```(?:json)?\s*/i', '', $cleaned) ?? $cleaned;
            $cleaned = preg_replace('/\s*```$/', '', $cleaned) ?? $cleaned;
            $cleaned = trim($cleaned);
        }

        $decoded = json_decode($cleaned, true);
        if (is_array($decoded)) {
            return $decoded;
        }

        // Fallback: extract the outermost JSON object if the model added surrounding commentary
        $firstBrace = strpos($cleaned, '{');
        $lastBrace = strrpos($cleaned, '}');
        if ($firstBrace !== false && $lastBrace !== false && $lastBrace > $firstBrace) {
            $slice = substr($cleaned, $firstBrace, $lastBrace - $firstBrace + 1);
            $decoded = json_decode($slice, true);
            if (is_array($decoded)) {
                return $decoded;
            }
        }

        throw new AiServiceException('Respons JSON dari layanan AI tidak valid. Silakan coba lagi.', 502);
    }

    protected function resolveCaBundle(): ?string
    {
        $configured = config('ai.ca_bundle');
        if (is_string($configured) && $configured !== '' && file_exists($configured)) {
            return $configured;
        }

        if (PHP_OS_FAMILY === 'Windows' && ! ini_get('curl.cainfo') && ! ini_get('openssl.cafile')) {
            $fallback = 'C:/Program Files/Git/mingw64/etc/ssl/certs/ca-bundle.crt';
            if (file_exists($fallback)) {
                return $fallback;
            }
        }

        return null;
    }

    /**
     * Validate user-supplied custom AI base URLs against SSRF and metadata endpoints.
     */
    protected function validateSafeBaseUrl(string $rawUrl): string
    {
        $url = rtrim(trim($rawUrl), '/');
        $parts = parse_url($url);

        if (! is_array($parts) || empty($parts['scheme']) || empty($parts['host'])) {
            throw new AiServiceException('Base URL AI tidak valid. Gunakan format https://api.contoh.com/v1.', 422);
        }

        $scheme = strtolower($parts['scheme']);
        $host = strtolower($parts['host']);

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw new AiServiceException('Base URL tidak boleh memuat kredensial pada URL.', 422);
        }

        if (! in_array($scheme, ['https', 'http'], true)) {
            throw new AiServiceException('Base URL hanya mendukung protokol HTTPS atau HTTP.', 422);
        }

        // Always block cloud metadata endpoints
        if ($host === '169.254.169.254' || $host === 'metadata.google.internal') {
            throw new AiServiceException('Base URL mengarah ke alamat internal yang diblokir.', 422);
        }

        $isLoopback = in_array($host, ['localhost', '127.0.0.1', '::1'], true);
        if ($scheme === 'http' && ! $isLoopback) {
            throw new AiServiceException('Gunakan HTTPS untuk Base URL eksternal (HTTP hanya diizinkan untuk localhost).', 422);
        }

        if ($isLoopback && ! app()->environment(['local', 'testing'])) {
            throw new AiServiceException('Base URL localhost hanya diizinkan pada lingkungan lokal.', 422);
        }

        if (! $isLoopback && filter_var($host, FILTER_VALIDATE_IP)) {
            $isPublic = filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE);
            if ($isPublic === false) {
                throw new AiServiceException('Base URL tidak boleh mengarah ke IP privat/internal.', 422);
            }
        }

        return $url;
    }
}
