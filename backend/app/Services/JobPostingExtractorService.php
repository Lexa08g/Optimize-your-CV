<?php

namespace App\Services;

use DOMDocument;
use DOMXPath;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class JobPostingExtractorService
{
    private const MAX_REDIRECTS = 3;

    private const MAX_BODY_BYTES = 2_097_152; // 2 MB

    private const TIMEOUT_SECONDS = 10;

    private const CACHE_TTL_MINUTES = 15;

    /**
     * Fetch and extract publicly accessible job posting information with strict SSRF guards.
     * Never attempts to bypass login walls, CAPTCHAs, or anti-bot restrictions.
     *
     * @return array{
     *   source_url: string,
     *   source_domain: string,
     *   job_title: string,
     *   company_name: string,
     *   location: string,
     *   employment_type: string,
     *   job_description: string,
     *   job_responsibilities: string,
     *   required_skills: array<int, string>,
     *   preferred_skills: array<int, string>,
     *   qualifications: string,
     *   work_experience_requirements: string,
     *   education_requirements: string,
     *   extraction_status: string,
     *   warning: ?string
     * }
     */
    public function extractFromUrl(string $url): array
    {
        $currentUrl = trim($url);
        $this->assertSafePublicUrl($currentUrl);

        $cacheKey = 'job_extract:'.hash('sha256', $currentUrl);
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return $cached;
        }

        $finalUrl = $currentUrl;
        $body = '';

        for ($hop = 0; $hop <= self::MAX_REDIRECTS; $hop++) {
            if ($hop > 0) {
                $this->assertSafePublicUrl($currentUrl);
            }
            $finalUrl = $currentUrl;

            $response = $this->fetchPublicPage($currentUrl);
            $status = $response->status();

            // Polite single retry on transient HTTP 429 rate-limit (respecting Retry-After up to 2s)
            if ($status === 429) {
                $retryAfter = min(max((int) $response->header('Retry-After', '2'), 1), 2);
                sleep($retryAfter);
                $response = $this->fetchPublicPage($currentUrl);
                $status = $response->status();
            }

            if ($status >= 300 && $status < 400) {
                $location = $response->header('Location');
                if (! $location || $hop === self::MAX_REDIRECTS) {
                    throw ValidationException::withMessages([
                        'url' => ['URL melakukan terlalu banyak redirect atau tujuan redirect tidak valid. Silakan gunakan input manual.'],
                    ]);
                }

                $nextUrl = $this->resolveRedirectUrl($currentUrl, $location);
                if (preg_match('/\/(authwall|login|signin|checkpoint|captcha)/i', $nextUrl)) {
                    throw ValidationException::withMessages([
                        'url' => ['Situs tujuan mengarahkan ke halaman login atau pembatasan akses. Silakan salin deskripsi pekerjaan dan gunakan metode input manual.'],
                    ]);
                }

                $currentUrl = $nextUrl;

                continue;
            }

            if ($status === 429) {
                throw ValidationException::withMessages([
                    'url' => ['Situs tujuan membatasi frekuensi permintaan sementara (HTTP 429). Tunggu 1–2 menit lalu coba lagi, atau salin deskripsi pekerjaan ke metode Input Manual.'],
                ]);
            }

            if (in_array($status, [401, 403], true)) {
                throw ValidationException::withMessages([
                    'url' => ['Situs tujuan membatasi akses publik atau memerlukan login/verifikasi. Silakan salin deskripsi pekerjaan dan gunakan metode input manual.'],
                ]);
            }

            if ($status >= 400) {
                throw ValidationException::withMessages([
                    'url' => ["Halaman lowongan mengembalikan status HTTP {$status}. Pastikan URL benar atau gunakan input manual."],
                ]);
            }

            $contentType = strtolower((string) $response->header('Content-Type'));
            if ($contentType !== '' && ! str_contains($contentType, 'text/html') && ! str_contains($contentType, 'application/xhtml+xml')) {
                throw ValidationException::withMessages([
                    'url' => ['URL tidak mengembalikan halaman web HTML. Silakan gunakan metode input manual.'],
                ]);
            }

            $contentLength = (int) $response->header('Content-Length', '0');
            if ($contentLength > self::MAX_BODY_BYTES) {
                throw ValidationException::withMessages([
                    'url' => ['Ukuran halaman melebihi batas maksimum (2 MB). Silakan salin deskripsi dan gunakan input manual.'],
                ]);
            }

            $body = (string) $response->body();
            if (strlen($body) > self::MAX_BODY_BYTES) {
                throw ValidationException::withMessages([
                    'url' => ['Ukuran konten halaman melebihi batas maksimum (2 MB). Silakan gunakan input manual.'],
                ]);
            }

            break;
        }

        $domain = strtolower((string) parse_url($finalUrl, PHP_URL_HOST));
        $parsedResult = $this->parseHtml($body, $finalUrl, $domain);

        if ($parsedResult['extraction_status'] === 'extracted') {
            Cache::put($cacheKey, $parsedResult, now()->addMinutes(self::CACHE_TTL_MINUTES));
        }

        return $parsedResult;
    }

    private function fetchPublicPage(string $url): Response
    {
        try {
            $request = Http::timeout(self::TIMEOUT_SECONDS)
                ->connectTimeout(5)
                ->withoutRedirecting()
                ->withHeaders([
                    'User-Agent' => 'CVRecommendationPlatform/1.0 (Public Job Extractor)',
                    'Accept' => 'text/html,application/xhtml+xml;q=0.9,*/*;q=0.8',
                    'Accept-Language' => 'id-ID,id;q=0.9,en-US;q=0.8,en;q=0.7',
                ]);

            $caBundle = $this->resolveCaBundle();
            if ($caBundle !== null) {
                $request = $request->withOptions(['verify' => $caBundle]);
            }

            return $request->get($url);
        } catch (\Throwable) {
            throw ValidationException::withMessages([
                'url' => ['Halaman lowongan tidak dapat diakses atau melebihi batas waktu. Silakan gunakan metode input manual.'],
            ]);
        }
    }

    /**
     * Validate URL syntax, protocol, port, and resolved IP addresses against SSRF.
     *
     * @return array<string, mixed>
     */
    public function assertSafePublicUrl(string $url): array
    {
        if (strlen($url) > 1000 || ! filter_var($url, FILTER_VALIDATE_URL)) {
            throw ValidationException::withMessages([
                'url' => ['Format URL tidak valid. Gunakan URL lengkap yang diawali http:// atau https://.'],
            ]);
        }

        $parts = parse_url($url);
        if (! is_array($parts)) {
            throw ValidationException::withMessages([
                'url' => ['URL tidak dapat diproses.'],
            ]);
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        if (! in_array($scheme, ['http', 'https'], true)) {
            throw ValidationException::withMessages([
                'url' => ['Hanya protokol http dan https yang diizinkan.'],
            ]);
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            throw ValidationException::withMessages([
                'url' => ['URL tidak boleh mengandung kredensial autentikasi.'],
            ]);
        }

        if (isset($parts['port']) && ! in_array((int) $parts['port'], [80, 443], true)) {
            throw ValidationException::withMessages([
                'url' => ['Port pada URL tidak diizinkan untuk ekstraksi publik.'],
            ]);
        }

        $host = strtolower(trim((string) ($parts['host'] ?? ''), '[]'));
        if ($host === '' || $host === 'localhost' || str_ends_with($host, '.local') || str_ends_with($host, '.internal')) {
            throw ValidationException::withMessages([
                'url' => ['Akses ke alamat lokal atau internal tidak diizinkan.'],
            ]);
        }

        // Direct IP check
        if (filter_var($host, FILTER_VALIDATE_IP)) {
            if (! $this->isPublicIp($host)) {
                throw ValidationException::withMessages([
                    'url' => ['Akses ke alamat IP internal atau privat tidak diizinkan.'],
                ]);
            }

            return $parts;
        }

        // DNS resolution check (IPv4 & IPv6)
        $ips = $this->resolveHostIps($host);
        if (empty($ips)) {
            throw ValidationException::withMessages([
                'url' => ['Domain tujuan tidak dapat ditemukan. Periksa kembali URL Anda.'],
            ]);
        }

        foreach ($ips as $ip) {
            if (! $this->isPublicIp($ip)) {
                throw ValidationException::withMessages([
                    'url' => ['URL mengarah ke alamat IP internal/privat dan diblokir demi keamanan.'],
                ]);
            }
        }

        return $parts;
    }

    public function isPublicIp(string $ip): bool
    {
        return filter_var(
            $ip,
            FILTER_VALIDATE_IP,
            FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
        ) !== false;
    }

    /**
     * @return array<int, string>
     */
    protected function resolveHostIps(string $host): array
    {
        $ips = [];

        $aRecords = @dns_get_record($host, DNS_A);
        if (is_array($aRecords)) {
            foreach ($aRecords as $record) {
                if (! empty($record['ip'])) {
                    $ips[] = $record['ip'];
                }
            }
        }

        $aaaaRecords = @dns_get_record($host, DNS_AAAA);
        if (is_array($aaaaRecords)) {
            foreach ($aaaaRecords as $record) {
                if (! empty($record['ipv6'])) {
                    $ips[] = $record['ipv6'];
                }
            }
        }

        if (empty($ips)) {
            $fallback = @gethostbynamel($host);
            if (is_array($fallback)) {
                $ips = $fallback;
            }
        }

        return array_values(array_unique($ips));
    }

    private function resolveRedirectUrl(string $baseUrl, string $location): string
    {
        if (preg_match('/^https?:\/\//i', $location)) {
            return $location;
        }

        $parts = parse_url($baseUrl);
        $scheme = $parts['scheme'] ?? 'https';
        $host = $parts['host'] ?? '';

        if (str_starts_with($location, '//')) {
            return $scheme.':'.$location;
        }

        if (str_starts_with($location, '/')) {
            return $scheme.'://'.$host.$location;
        }

        $basePath = $parts['path'] ?? '/';
        $dir = rtrim(dirname($basePath), '/');

        return $scheme.'://'.$host.$dir.'/'.$location;
    }

    /**
     * @return array<string, mixed>
     */
    private function parseHtml(string $html, string $finalUrl, string $domain): array
    {
        $dom = new DOMDocument;
        $prev = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        $xpath = new DOMXPath($dom);

        $result = [
            'source_url' => $finalUrl,
            'source_domain' => $domain,
            'job_title' => '',
            'company_name' => '',
            'location' => '',
            'employment_type' => '',
            'job_description' => '',
            'job_responsibilities' => '',
            'required_skills' => [],
            'preferred_skills' => [],
            'qualifications' => '',
            'work_experience_requirements' => '',
            'education_requirements' => '',
            'extraction_status' => 'partial',
            'warning' => null,
        ];

        // 1. Try JSON-LD JobPosting structured data first
        $jsonLd = $this->extractJsonLdJobPosting($xpath);
        if ($jsonLd !== null) {
            $result['job_title'] = $this->cleanLine((string) ($jsonLd['title'] ?? ''));
            $result['company_name'] = $this->cleanLine((string) ($jsonLd['hiringOrganization']['name'] ?? ''));
            $result['employment_type'] = is_array($jsonLd['employmentType'] ?? null)
                ? implode(', ', array_map('strval', $jsonLd['employmentType']))
                : $this->cleanLine((string) ($jsonLd['employmentType'] ?? ''));
            $result['location'] = $this->extractJsonLdLocation($jsonLd['jobLocation'] ?? null);
            $result['job_description'] = $this->htmlToPlainText((string) ($jsonLd['description'] ?? ''));
            $result['job_responsibilities'] = $this->flattenValue($jsonLd['responsibilities'] ?? '');
            $result['qualifications'] = $this->flattenValue($jsonLd['qualifications'] ?? '');
            $result['education_requirements'] = $this->flattenValue($jsonLd['educationRequirements'] ?? '');
            $result['work_experience_requirements'] = $this->flattenValue($jsonLd['experienceRequirements'] ?? '');
            $result['required_skills'] = $this->extractSkillsList($jsonLd['skills'] ?? null);
        }

        // 2. Fallback to common public job-page markup, meta tags & headings
        if ($result['job_title'] === '') {
            $result['job_title'] = $this->firstNonEmpty([
                $this->queryText($xpath, '//*[contains(@class,"top-card-layout__title")]'),
                $this->queryText($xpath, '//h1'),
                $this->queryAttr($xpath, '//meta[@property="og:title"]/@content'),
                $this->queryText($xpath, '//title'),
            ]);
        }

        if ($result['company_name'] === '') {
            $result['company_name'] = $this->firstNonEmpty([
                $this->queryText($xpath, '//*[contains(@class,"topcard__org-name-link")]'),
                $this->queryAttr($xpath, '//meta[@property="og:site_name"]/@content'),
            ]);
        }

        if ($result['location'] === '') {
            $result['location'] = $this->firstNonEmpty([
                $this->queryText($xpath, '//*[contains(@class,"topcard__flavor--bullet")]'),
            ]);
        }

        if ($result['job_description'] === '') {
            $focusedDescNode = $xpath->query('//*[contains(@class,"show-more-less-html__markup")]')->item(0)
                ?? $xpath->query('//*[contains(@class,"description__text")]')->item(0);

            $result['job_description'] = $focusedDescNode
                ? $this->htmlToPlainText($dom->saveHTML($focusedDescNode) ?: '')
                : $this->extractMainReadableText($dom, $xpath);
        }

        $result['job_title'] = Str::limit($this->cleanLine($result['job_title']), 200, '');
        $result['company_name'] = Str::limit($this->cleanLine($result['company_name']), 180, '');
        $result['location'] = Str::limit($this->cleanLine($result['location']), 180, '');
        $result['employment_type'] = Str::limit($this->cleanLine($result['employment_type']), 80, '');
        $result['job_description'] = Str::limit(trim($result['job_description']), 25000, '');

        if ($result['job_description'] === '' || mb_strlen($result['job_description']) < 40) {
            $result['extraction_status'] = 'partial';
            $result['warning'] = 'Konten deskripsi lowongan tidak sepenuhnya tersedia secara publik (kemungkinan halaman dirender dengan JavaScript atau dibatasi). Silakan lengkapi deskripsi secara manual sebelum menyimpan.';
        } else {
            $result['extraction_status'] = ($result['job_title'] !== '' && $result['job_description'] !== '')
                ? 'extracted'
                : 'partial';
        }

        return $result;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function extractJsonLdJobPosting(DOMXPath $xpath): ?array
    {
        $nodes = $xpath->query('//script[@type="application/ld+json"]');
        if (! $nodes) {
            return null;
        }

        foreach ($nodes as $node) {
            $decoded = json_decode(trim($node->textContent), true);
            if (! is_array($decoded)) {
                continue;
            }

            $candidates = isset($decoded['@graph']) && is_array($decoded['@graph'])
                ? $decoded['@graph']
                : (array_is_list($decoded) ? $decoded : [$decoded]);

            foreach ($candidates as $item) {
                if (! is_array($item)) {
                    continue;
                }
                $type = $item['@type'] ?? '';
                if ($type === 'JobPosting' || (is_array($type) && in_array('JobPosting', $type, true))) {
                    return $item;
                }
            }
        }

        return null;
    }

    private function extractJsonLdLocation(mixed $location): string
    {
        if (is_string($location)) {
            return $this->cleanLine($location);
        }

        if (is_array($location)) {
            if (array_is_list($location) && isset($location[0])) {
                return $this->extractJsonLdLocation($location[0]);
            }

            $address = $location['address'] ?? $location;
            if (is_string($address)) {
                return $this->cleanLine($address);
            }
            if (is_array($address)) {
                $parts = array_filter([
                    $address['addressLocality'] ?? null,
                    $address['addressRegion'] ?? null,
                    $address['addressCountry'] ?? null,
                ], fn ($v) => is_string($v) && trim($v) !== '');

                return implode(', ', $parts);
            }
        }

        return '';
    }

    private function flattenValue(mixed $value): string
    {
        if (is_string($value)) {
            return $this->htmlToPlainText($value);
        }

        if (is_array($value)) {
            $parts = [];
            foreach ($value as $item) {
                if (is_string($item)) {
                    $parts[] = $this->cleanLine($item);
                } elseif (is_array($item)) {
                    $text = $item['description'] ?? $item['credentialCategory'] ?? $item['monthsOfExperience'] ?? '';
                    if ($text !== '') {
                        $parts[] = is_numeric($text) ? "{$text} bulan pengalaman" : $this->cleanLine((string) $text);
                    }
                }
            }

            return implode("\n", array_filter($parts));
        }

        return '';
    }

    /**
     * @return array<int, string>
     */
    private function extractSkillsList(mixed $skills): array
    {
        if (is_string($skills)) {
            $parts = preg_split('/[,;\n]+/', $skills) ?: [];

            return array_values(array_filter(array_map(fn ($s) => $this->cleanLine($s), $parts)));
        }

        if (is_array($skills)) {
            return array_values(array_filter(array_map(
                fn ($s) => is_string($s) ? $this->cleanLine($s) : '',
                $skills
            )));
        }

        return [];
    }

    private function extractMainReadableText(DOMDocument $dom, DOMXPath $xpath): string
    {
        foreach ($xpath->query('//script|//style|//noscript|//svg|//nav|//footer|//header') ?: [] as $node) {
            $node->parentNode?->removeChild($node);
        }

        $targetNode = $xpath->query('//main')->item(0)
            ?? $xpath->query('//article')->item(0)
            ?? $xpath->query('//body')->item(0);

        if (! $targetNode) {
            return '';
        }

        return $this->htmlToPlainText($dom->saveHTML($targetNode) ?: '');
    }

    private function htmlToPlainText(string $html): string
    {
        $html = preg_replace('/<(br|\/p|\/div|\/li|\/h[1-6])[^>]*>/i', "\n", $html) ?? $html;
        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        $text = preg_replace('/[ \t]+/', ' ', $text) ?? $text;
        $text = preg_replace("/\n{3,}/", "\n\n", $text) ?? $text;

        return trim($text);
    }

    private function queryText(DOMXPath $xpath, string $query): string
    {
        $node = $xpath->query($query)?->item(0);

        return $node ? $this->cleanLine($node->textContent) : '';
    }

    private function queryAttr(DOMXPath $xpath, string $query): string
    {
        $node = $xpath->query($query)?->item(0);

        return $node ? $this->cleanLine($node->nodeValue ?? '') : '';
    }

    /**
     * @param  array<int, string>  $values
     */
    private function firstNonEmpty(array $values): string
    {
        foreach ($values as $value) {
            $trimmed = trim($value);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        return '';
    }

    private function cleanLine(string $value): string
    {
        $decoded = html_entity_decode(strip_tags($value), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace('/\s+/', ' ', $decoded) ?? $decoded);
    }

    private function resolveCaBundle(): ?string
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
}
