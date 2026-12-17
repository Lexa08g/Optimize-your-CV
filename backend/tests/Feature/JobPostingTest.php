<?php

namespace Tests\Feature;

use App\Services\JobPostingExtractorService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class JobPostingTest extends TestCase
{
    use RefreshDatabase;

    private const WS_OWNER = 'ws-job-owner-1111';

    private const WS_OTHER = 'ws-job-other-2222';

    public function test_workspace_can_create_search_filter_update_and_delete_manual_job_posting(): void
    {
        $headers = ['X-Workspace-Id' => self::WS_OWNER];

        $create = $this->withHeaders($headers)->postJson('/api/job-postings', [
            'input_method' => 'manual',
            'job_title' => 'Backend Laravel Developer',
            'company_name' => 'PT Nusantara Tech',
            'location' => 'Jakarta',
            'employment_type' => 'Full-time',
            'job_description' => 'Membangun REST API menggunakan Laravel dan MySQL untuk platform web.',
            'required_skills' => ['PHP', 'Laravel', 'MySQL'],
            'preferred_skills' => ['Docker'],
        ]);

        $create->assertCreated()
            ->assertJsonPath('data.job_title', 'Backend Laravel Developer')
            ->assertJsonPath('data.input_method', 'manual');

        $jobId = $create->json('data.id');

        // Search & filter
        $this->withHeaders($headers)
            ->getJson('/api/job-postings?search=Laravel&input_method=manual')
            ->assertOk()
            ->assertJsonCount(1, 'data');

        $this->withHeaders($headers)
            ->getJson('/api/job-postings?input_method=url')
            ->assertOk()
            ->assertJsonCount(0, 'data');

        // Update
        $this->withHeaders($headers)
            ->putJson("/api/job-postings/{$jobId}", [
                'job_title' => 'Senior Backend Laravel Developer',
                'job_description' => 'Memimpin arsitektur REST API menggunakan Laravel dan MySQL.',
            ])
            ->assertOk()
            ->assertJsonPath('data.job_title', 'Senior Backend Laravel Developer');

        // Delete
        $this->withHeaders($headers)
            ->deleteJson("/api/job-postings/{$jobId}")
            ->assertOk();

        $this->assertDatabaseMissing('job_postings', ['id' => $jobId]);
    }

    public function test_job_posting_ownership_is_isolated_between_workspaces(): void
    {
        $ownerHeaders = ['X-Workspace-Id' => self::WS_OWNER];
        $otherHeaders = ['X-Workspace-Id' => self::WS_OTHER];

        $create = $this->withHeaders($ownerHeaders)->postJson('/api/job-postings', [
            'job_title' => 'QA Engineer',
            'job_description' => 'Melakukan pengujian otomatis dan manual pada aplikasi web.',
        ])->assertCreated();

        $jobId = $create->json('data.id');

        $this->withHeaders($otherHeaders)->getJson('/api/job-postings')->assertOk()->assertJsonCount(0, 'data');
        $this->withHeaders($otherHeaders)->getJson("/api/job-postings/{$jobId}")->assertForbidden();
        $this->withHeaders($otherHeaders)->putJson("/api/job-postings/{$jobId}", ['job_title' => 'Edited'])->assertForbidden();
        $this->withHeaders($otherHeaders)->deleteJson("/api/job-postings/{$jobId}")->assertForbidden();
    }

    public function test_ssrf_protection_blocks_localhost_and_internal_ip_addresses(): void
    {
        $headers = ['X-Workspace-Id' => self::WS_OWNER];

        $dangerousUrls = [
            'http://localhost/admin',
            'http://127.0.0.1/secret',
            'http://169.254.169.254/latest/meta-data/',
            'http://10.0.0.5/internal',
            'http://192.168.1.1/router',
            'http://example.com:8080/internal-port',
            'http://user:pass@example.com/private',
        ];

        foreach ($dangerousUrls as $url) {
            $this->withHeaders($headers)
                ->postJson('/api/job-postings/extract-url', ['url' => $url])
                ->assertUnprocessable()
                ->assertJsonValidationErrors(['url']);
        }
    }

    public function test_url_extractor_parses_public_json_ld_job_posting(): void
    {
        $this->app->bind(JobPostingExtractorService::class, function () {
            return new class extends JobPostingExtractorService
            {
                protected function resolveHostIps(string $host): array
                {
                    return ['93.184.216.34'];
                }
            };
        });

        $html = <<<'HTML'
<!doctype html>
<html>
<head>
  <title>Frontend Developer - Example Corp</title>
  <script type="application/ld+json">
  {
    "@context": "https://schema.org/",
    "@type": "JobPosting",
    "title": "Frontend Developer (React)",
    "hiringOrganization": { "name": "Example Corp" },
    "employmentType": "FULL_TIME",
    "jobLocation": { "address": { "addressLocality": "Jakarta", "addressCountry": "Indonesia" } },
    "description": "<p>Kami mencari Frontend Developer yang menguasai React.js, Tailwind CSS, dan REST API integration untuk membangun aplikasi web modern.</p>",
    "skills": "React, Tailwind CSS, JavaScript"
  }
  </script>
</head>
<body><h1>Frontend Developer (React)</h1></body>
</html>
HTML;

        Http::fake([
            'https://careers.example.com/jobs/frontend' => Http::response($html, 200, ['Content-Type' => 'text/html; charset=UTF-8']),
        ]);

        $response = $this->withHeaders(['X-Workspace-Id' => self::WS_OWNER])
            ->postJson('/api/job-postings/extract-url', [
                'url' => 'https://careers.example.com/jobs/frontend',
            ]);

        $response->assertOk()
            ->assertJsonPath('data.job_title', 'Frontend Developer (React)')
            ->assertJsonPath('data.company_name', 'Example Corp')
            ->assertJsonPath('data.location', 'Jakarta, Indonesia')
            ->assertJsonPath('data.extraction_status', 'extracted')
            ->assertJsonPath('data.required_skills.0', 'React');
    }

    public function test_url_extractor_handles_restricted_403_pages_gracefully(): void
    {
        $this->app->bind(JobPostingExtractorService::class, function () {
            return new class extends JobPostingExtractorService
            {
                protected function resolveHostIps(string $host): array
                {
                    return ['93.184.216.34'];
                }
            };
        });

        Http::fake([
            'https://protected.example.com/jobs/1' => Http::response('Forbidden', 403),
        ]);

        $this->withHeaders(['X-Workspace-Id' => self::WS_OWNER])
            ->postJson('/api/job-postings/extract-url', [
                'url' => 'https://protected.example.com/jobs/1',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['url']);
    }
}
