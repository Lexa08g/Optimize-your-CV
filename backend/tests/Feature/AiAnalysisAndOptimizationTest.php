<?php

namespace Tests\Feature;

use App\Exceptions\AiServiceException;
use App\Models\CvExtractedData;
use App\Models\JobPosting;
use App\Models\UserCvDocument;
use App\Services\Ai\Contracts\AiProviderInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class AiAnalysisAndOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private const WS_OWNER = 'ws-ai-owner-1111';

    private const WS_OTHER = 'ws-ai-other-2222';

    /** @var array<int, array<string, mixed>> */
    private array $capturedOptions = [];

    /** @var array<int, string> */
    private array $capturedUserPrompts = [];

    private function createCvAndJob(string $workspaceId): array
    {
        $cv = UserCvDocument::create([
            'workspace_id' => $workspaceId,
            'title' => 'CV Backend Budi',
            'original_filename' => 'budi.pdf',
            'stored_path' => 'cvs/'.$workspaceId.'/budi.pdf',
            'disk' => 'local',
            'mime_type' => 'application/pdf',
            'file_extension' => 'pdf',
            'file_size' => 12000,
            'extraction_status' => 'parsed',
            'raw_extracted_text' => 'Budi Santoso - Backend Developer Laravel MySQL REST API',
            'is_confirmed' => true,
        ]);

        CvExtractedData::create([
            'cv_document_id' => $cv->id,
            'personal_info' => [
                'full_name' => 'Budi Santoso',
                'headline' => 'Backend Developer • DevOps Enthusiast',
                'email' => 'budi@example.com',
                'phone' => '081234567890',
                'location' => 'Jakarta',
                'github_url' => 'https://github.com/budisantoso',
                'linkedin_url' => 'https://linkedin.com/in/budisantoso',
            ],
            'professional_summary' => 'Fresh graduate pengembang backend menggunakan Laravel dan MySQL.',
            'skill_groups' => [
                ['category' => 'Programming Languages', 'items' => ['PHP', 'JavaScript']],
                ['category' => 'Backend & Frameworks', 'items' => ['Laravel', 'REST API']],
                ['category' => 'Database', 'items' => ['MySQL']],
            ],
            'education' => [
                ['institution' => 'Universitas Indonesia', 'degree' => 'S1', 'field_of_study' => 'Informatika', 'period' => '2021-2025'],
            ],
            'work_experience' => [
                ['company' => 'PT Nusantara', 'role' => 'Backend Intern', 'period' => '2024', 'description' => 'Membangun REST API Laravel dan MySQL.'],
            ],
            'internship_experience' => [],
            'projects' => [
                [
                    'name' => 'Inventori API',
                    'tech_stack' => 'Laravel, MySQL',
                    'client_or_type' => 'Personal Project',
                    'url_label' => 'Source',
                    'url' => 'https://github.com/budisantoso/inventori-api',
                    'description' => 'REST API manajemen stok barang.',
                ],
            ],
            'organizations' => [],
            'technical_skills' => ['PHP', 'Laravel', 'MySQL', 'REST API'],
            'soft_skills' => ['Komunikasi'],
            'certifications' => [],
            'currently_learning' => ['Docker containerization & CI/CD'],
        ]);

        $job = JobPosting::create([
            'workspace_id' => $workspaceId,
            'input_method' => 'manual',
            'job_title' => 'Backend Developer (Laravel)',
            'company_name' => 'PT Tech Maju',
            'job_description' => 'Mencari Backend Developer yang menguasai PHP, Laravel, MySQL, REST API, dan Docker.',
            'extraction_status' => 'manual',
        ]);

        return [$cv, $job];
    }

    private function bindMockAiProvider(): void
    {
        $this->capturedOptions = [];
        $this->capturedUserPrompts = [];
        $capturedOptions = &$this->capturedOptions;
        $capturedUserPrompts = &$this->capturedUserPrompts;

        $this->app->bind(AiProviderInterface::class, function () use (&$capturedOptions, &$capturedUserPrompts) {
            return new class($capturedOptions, $capturedUserPrompts) implements AiProviderInterface
            {
                public function __construct(
                    private array &$capturedOptions,
                    private array &$capturedUserPrompts
                ) {}

                public function generateJson(string $systemPrompt, string $userPrompt, array $options = []): array
                {
                    $this->capturedOptions[] = $options;
                    $this->capturedUserPrompts[] = $userPrompt;

                    if (str_contains($systemPrompt, 'Reply only JSON: {"ok":true}')) {
                        return [
                            'data' => ['ok' => true],
                            'provider' => 'gemini',
                            'model' => $options['model'] ?? 'gemini-2.5-flash-lite',
                            'prompt_tokens' => 5,
                            'completion_tokens' => 4,
                            'total_tokens' => 9,
                            'latency_ms' => 110,
                        ];
                    }

                    if (str_contains($systemPrompt, 'Buat 3 opsi draf jawaban')) {
                        return [
                            'data' => [
                                'suggested_answers' => [
                                    'Membangun 15 endpoint REST API dengan Laravel Sanctum dan dokumentasi OpenAPI.',
                                    'Mengembangkan modul autentikasi dan manajemen data stok menggunakan Laravel & MySQL.',
                                ],
                            ],
                            'provider' => 'gemini',
                            'model' => 'gemini-3.1-flash-lite',
                            'prompt_tokens' => 90,
                            'completion_tokens' => 60,
                            'total_tokens' => 150,
                            'latency_ms' => 240,
                        ];
                    }

                    if (str_contains($systemPrompt, 'Evidence-Based CV Analysis')) {
                        return [
                            'data' => [
                                'job_requirements' => [
                                    'role_category' => 'Backend Developer',
                                    'required_skills' => ['PHP', 'Laravel', 'MySQL', 'REST API'],
                                    'preferred_skills' => ['Docker'],
                                    'technical_qualifications' => ['Pengalaman membangun REST API'],
                                    'educational_requirements' => ['S1 Informatika atau setara'],
                                    'work_experience_requirements' => ['Pengalaman magang/kerja backend'],
                                    'responsibilities' => ['Mengembangkan layanan backend'],
                                ],
                                'summary' => 'CV Anda memiliki bukti kuat pada Laravel, MySQL, dan REST API.',
                                'matching_results' => [
                                    [
                                        'category' => 'required_skills',
                                        'requirement_name' => 'Laravel',
                                        'match_status' => 'SUPPORTED',
                                        'cv_evidence' => 'Membangun REST API Laravel dan MySQL di PT Nusantara.',
                                        'cv_section' => 'Work Experience',
                                        'explanation' => 'Didukung bukti langsung di pengalaman kerja dan keterampilan teknis.',
                                        'recommendation' => 'Pertahankan dan jelaskan kompleksitas endpoint yang dibangun.',
                                    ],
                                    [
                                        'category' => 'preferred_skills',
                                        'requirement_name' => 'Docker',
                                        'match_status' => 'NOT FOUND',
                                        'cv_evidence' => null,
                                        'cv_section' => null,
                                        'explanation' => 'Belum tercantum bukti penggunaan Docker pada CV.',
                                        'recommendation' => 'Jika pernah menggunakan Docker di proyek, Anda dapat menambahkannya.',
                                    ],
                                    [
                                        'category' => 'experience',
                                        'requirement_name' => 'Pengalaman Backend',
                                        'match_status' => 'PARTIALLY SUPPORTED',
                                        'cv_evidence' => 'Backend Intern di PT Nusantara (2024).',
                                        'cv_section' => 'Work Experience',
                                        'explanation' => 'Ada pengalaman magang relevan, namun deskripsi masih singkat.',
                                        'recommendation' => 'Perjelas ruang lingkup tugas nyata selama magang.',
                                    ],
                                    [
                                        'category' => 'education_qualifications',
                                        'requirement_name' => 'S1 Informatika',
                                        'match_status' => 'SUPPORTED',
                                        'cv_evidence' => 'Universitas Indonesia - S1 Informatika (2021-2025).',
                                        'cv_section' => 'Education',
                                        'explanation' => 'Sesuai dengan persyaratan pendidikan.',
                                        'recommendation' => 'Sudah jelas.',
                                    ],
                                ],
                                'gap_summary' => [
                                    'strengths' => ['Menguasai Laravel, MySQL, dan REST API dengan bukti proyek nyata.'],
                                    'key_gaps' => ['Docker belum tercantum di CV.'],
                                    'confirmation_needed' => ['Apakah Anda pernah menggunakan Docker dalam proyek lokal/deployment?'],
                                ],
                                'recommendations' => [
                                    [
                                        'category' => 'experience_clarification',
                                        'priority' => 'high',
                                        'title' => 'Perjelas kontribusi REST API saat magang di PT Nusantara',
                                        'reason' => 'Posisi ini menekankan pengembangan REST API yang terstruktur.',
                                        'evidence_reference' => 'Work Experience: Backend Intern PT Nusantara',
                                        'suggested_action' => 'Jelaskan modul utama yang benar-benar Anda kerjakan.',
                                        'needs_user_confirmation' => false,
                                        'confirmation_question' => null,
                                        'suggested_answers' => [
                                            'Membangun REST API Laravel dengan autentikasi dan validasi terstruktur di PT Nusantara.',
                                        ],
                                    ],
                                    [
                                        'category' => 'missing_skill',
                                        'priority' => 'medium',
                                        'title' => 'Konfirmasi pengalaman Docker',
                                        'reason' => 'Docker tercantum sebagai preferred skill.',
                                        'evidence_reference' => null,
                                        'suggested_action' => 'Tambahkan hanya jika Anda memang pernah menggunakannya.',
                                        'needs_user_confirmation' => true,
                                        'confirmation_question' => 'Apakah Anda pernah menggunakan Docker di kuliah atau proyek pribadi?',
                                    ],
                                ],
                            ],
                            'provider' => 'gemini',
                            'model' => 'gemini-2.5-flash-lite',
                            'prompt_tokens' => 420,
                            'completion_tokens' => 380,
                            'total_tokens' => 800,
                            'latency_ms' => 520,
                        ];
                    }

                    // Optimization response
                    return [
                        'data' => [
                            'optimized_content' => [
                                'personal_info' => [
                                    'full_name' => 'Budi Santoso',
                                    'headline' => 'Backend Developer • DevOps Enthusiast',
                                    'email' => 'budi@example.com',
                                    'phone' => '081234567890',
                                    'location' => 'Jakarta',
                                    'linkedin_url' => 'https://linkedin.com/in/budisantoso',
                                    'github_url' => 'https://github.com/budisantoso',
                                    'portfolio_url' => '',
                                ],
                                'professional_summary' => 'Lulusan S1 Informatika dengan pengalaman membangun REST API menggunakan PHP, Laravel, dan MySQL.',
                                'skill_groups' => [
                                    ['category' => 'Programming Languages', 'items' => ['PHP', 'JavaScript']],
                                    ['category' => 'Backend & Frameworks', 'items' => ['Laravel', 'REST API']],
                                    ['category' => 'Database', 'items' => ['MySQL']],
                                ],
                                'education' => [
                                    ['institution' => 'Universitas Indonesia', 'degree' => 'S1', 'field_of_study' => 'Informatika', 'period' => '2021-2025'],
                                ],
                                'work_experience' => [
                                    ['company' => 'PT Nusantara', 'role' => 'Backend Intern', 'period' => '2024', 'description' => "- Membangun 15 endpoint REST API dengan Laravel dan MySQL.\n- Mengelola autentikasi token dan dokumentasi API."],
                                ],
                                'internship_experience' => [],
                                'projects' => [
                                    [
                                        'name' => 'Inventori API',
                                        'tech_stack' => 'Laravel, MySQL',
                                        'client_or_type' => 'Personal Project',
                                        'url_label' => 'Source',
                                        'url' => 'https://github.com/budisantoso/inventori-api',
                                        'description' => '- Mengembangkan layanan REST API untuk manajemen stok barang.',
                                    ],
                                ],
                                'organizations' => [],
                                'technical_skills' => ['Laravel', 'PHP', 'MySQL', 'REST API'],
                                'soft_skills' => ['Komunikasi'],
                                'certifications' => [],
                                'currently_learning' => ['Docker containerization & CI/CD'],
                            ],
                            'section_order' => [
                                'professional_summary',
                                'technical_skills',
                                'projects',
                                'work_experience',
                                'internship_experience',
                                'education',
                                'currently_learning',
                                'certifications',
                                'organizations',
                                'soft_skills',
                            ],
                            'change_highlights' => [
                                [
                                    'section' => 'Work Experience',
                                    'what_changed' => 'Menambahkan detail 15 endpoint REST API sesuai catatan pengguna.',
                                    'why' => 'Memperkuat bukti pengalaman backend untuk lowongan target.',
                                ],
                            ],
                            'clarification_questions' => [],
                        ],
                        'provider' => 'gemini',
                        'model' => 'gemini-3.5-flash-lite',
                        'prompt_tokens' => 500,
                        'completion_tokens' => 410,
                        'total_tokens' => 910,
                        'latency_ms' => 850,
                    ];
                }
            };
        });
    }

    public function test_health_status_and_byok_key_verification_endpoints(): void
    {
        $this->bindMockAiProvider();

        $this->getJson('/api/health')
            ->assertOk()
            ->assertJsonPath('status', 'ok')
            ->assertJsonPath('mode', 'open-source-byok');

        $this->withHeaders(['X-Workspace-Id' => self::WS_OWNER])
            ->getJson('/api/ai/status')
            ->assertOk()
            ->assertJsonStructure([
                'data' => [
                    'has_server_key',
                    'supported_providers' => [['id', 'label']],
                ],
            ]);

        $this->withHeaders([
            'X-Workspace-Id' => self::WS_OWNER,
            'X-Ai-Api-Key' => 'sk-proj-user-own-key',
            'X-Ai-Provider' => 'openai',
        ])
            ->postJson('/api/ai/verify-key')
            ->assertOk()
            ->assertJsonPath('data.valid', true)
            ->assertJsonPath('data.provider', 'gemini');

        $this->assertSame('sk-proj-user-own-key', $this->capturedOptions[0]['api_key'] ?? null);
        $this->assertSame('openai', $this->capturedOptions[0]['provider'] ?? null);
    }

    public function test_end_to_end_byok_analysis_selectable_recommendations_editor_and_editorial_serif_pdf(): void
    {
        $this->bindMockAiProvider();

        $headers = [
            'X-Workspace-Id' => self::WS_OWNER,
            'X-Ai-Api-Key' => 'byok-secret-key-xyz',
        ];
        [$cv, $job] = $this->createCvAndJob(self::WS_OWNER);

        // 1. Run AI Analysis with BYOK header
        $analysisRes = $this->withHeaders($headers)->postJson('/api/analyses', [
            'cv_document_id' => $cv->id,
            'job_posting_id' => $job->id,
        ]);

        $analysisRes->assertCreated()
            ->assertJsonPath('data.compatibility_score', 71)
            ->assertJsonCount(4, 'data.matching_results')
            ->assertJsonCount(2, 'data.recommendations');

        // Confirm entire analysis completed in ONE single token-saving AI call (not 3)
        $this->assertCount(1, $this->capturedOptions);
        $this->assertSame('byok-secret-key-xyz', $this->capturedOptions[0]['api_key'] ?? null);
        // Confirm redundant raw_text was NOT duplicated when structured CV data already exists
        $this->assertStringNotContainsString('raw_text', (string) ($this->capturedUserPrompts[0] ?? ''));

        $analysisId = $analysisRes->json('data.id');
        $firstRecId = $analysisRes->json('data.recommendations.0.id');

        // 1b. Verify initial suggested_answers returned & on-demand AI answer suggestion endpoint works
        $analysisRes->assertJsonCount(1, 'data.recommendations.0.suggested_answers');

        $this->withHeaders($headers)
            ->postJson("/api/analyses/{$analysisId}/recommendations/{$firstRecId}/suggest-answer", [
                'current_note' => 'bikin api laravel',
            ])
            ->assertOk()
            ->assertJsonPath('data.recommendation_id', $firstRecId)
            ->assertJsonCount(2, 'data.suggested_answers');

        // 2. Optimize directly without paywall/credits, including selected recommendation + user note
        $optRes = $this->withHeaders($headers)
            ->postJson("/api/analyses/{$analysisId}/optimize", [
                'selected_recommendations' => [
                    [
                        'id' => $firstRecId,
                        'user_note' => 'Membangun 15 endpoint REST API dengan Laravel',
                    ],
                ],
            ]);

        $optRes->assertCreated()
            ->assertJsonPath('data.template_name', 'editorial_serif')
            ->assertJsonPath('data.optimized_content.personal_info.full_name', 'Budi Santoso')
            ->assertJsonPath('data.optimized_content.personal_info.headline', 'Backend Developer • DevOps Enthusiast')
            ->assertJsonPath('data.optimized_content.skill_groups.0.category', 'Programming Languages')
            ->assertJsonPath('data.optimized_content.currently_learning.0', 'Docker containerization & CI/CD')
            ->assertJsonCount(1, 'data.selected_recommendations')
            ->assertJsonPath('data.selected_recommendations.0.id', $firstRecId)
            ->assertJsonPath('data.selected_recommendations.0.user_note', 'Membangun 15 endpoint REST API dengan Laravel');

        // Verify the optimization prompt actually received the user's selected recommendation note
        $lastPrompt = end($this->capturedUserPrompts);
        $this->assertStringContainsString('Membangun 15 endpoint REST API dengan Laravel', (string) $lastPrompt);

        $optimizedId = $optRes->json('data.id');

        // 3. Edit CV in CV Editor (keep editorial_serif & hide organizations)
        $this->withHeaders($headers)
            ->putJson("/api/optimized-cvs/{$optimizedId}", [
                'title' => 'CV Backend Budi Final',
                'template_name' => 'editorial_serif',
                'hidden_sections' => ['organizations'],
            ])
            ->assertOk()
            ->assertJsonPath('data.title', 'CV Backend Budi Final')
            ->assertJsonPath('data.template_name', 'editorial_serif');

        // 4. Export Editorial Serif PDF -> valid PDF stream with expected sections
        $pdfRes = $this->withHeaders($headers)
            ->get("/api/optimized-cvs/{$optimizedId}/export-pdf");

        $pdfRes->assertOk();
        $this->assertStringContainsString('application/pdf', (string) $pdfRes->headers->get('Content-Type'));
        $pdfBytes = $pdfRes->getContent();
        $this->assertStringStartsWith('%PDF', $pdfBytes);

        // Parse PDF text to verify Editorial Serif structure renders cleanly
        $parser = new Parser;
        $pdfText = $parser->parseContent($pdfBytes)->getText();
        $this->assertStringContainsString('BUDI SANTOSO', $pdfText);
        $this->assertStringContainsString('ABOUT ME', $pdfText);
        $this->assertStringContainsString('TECHNICAL SKILLS', $pdfText);
        $this->assertStringContainsString('Programming Languages:', $pdfText);
        $this->assertStringContainsString('PROJECT EXPERIENCE', $pdfText);
        $this->assertStringContainsString('CURRENTLY LEARNING', $pdfText);
    }

    public function test_ai_rate_limit_error_is_handled_gracefully(): void
    {
        $this->app->bind(AiProviderInterface::class, function () {
            return new class implements AiProviderInterface
            {
                public function generateJson(string $systemPrompt, string $userPrompt, array $options = []): array
                {
                    throw new AiServiceException('Rate limit Gemini tercapai.', 429, true);
                }
            };
        });

        [$cv, $job] = $this->createCvAndJob(self::WS_OWNER);

        $this->withHeaders(['X-Workspace-Id' => self::WS_OWNER])
            ->postJson('/api/analyses', [
                'cv_document_id' => $cv->id,
                'job_posting_id' => $job->id,
            ])
            ->assertStatus(429)
            ->assertJsonPath('rate_limited', true);
    }

    public function test_analysis_and_optimized_cv_are_strictly_isolated_between_workspaces(): void
    {
        $this->bindMockAiProvider();

        $ownerHeaders = ['X-Workspace-Id' => self::WS_OWNER, 'X-Gemini-Api-Key' => 'key-1'];
        $otherHeaders = ['X-Workspace-Id' => self::WS_OTHER, 'X-Gemini-Api-Key' => 'key-2'];

        [$cv, $job] = $this->createCvAndJob(self::WS_OWNER);

        $analysisId = $this->withHeaders($ownerHeaders)
            ->postJson('/api/analyses', [
                'cv_document_id' => $cv->id,
                'job_posting_id' => $job->id,
            ])
            ->assertCreated()
            ->json('data.id');

        $optimizedId = $this->withHeaders($ownerHeaders)
            ->postJson("/api/analyses/{$analysisId}/optimize")
            ->assertCreated()
            ->json('data.id');

        // Another workspace is blocked from every endpoint of owner's resources
        $this->withHeaders($otherHeaders)->getJson('/api/analyses')->assertOk()->assertJsonCount(0, 'data');
        $this->withHeaders($otherHeaders)->getJson('/api/optimized-cvs')->assertOk()->assertJsonCount(0, 'data');
        $this->withHeaders($otherHeaders)->getJson("/api/analyses/{$analysisId}")->assertForbidden();
        $this->withHeaders($otherHeaders)->postJson("/api/analyses/{$analysisId}/optimize")->assertForbidden();
        $this->withHeaders($otherHeaders)->getJson("/api/optimized-cvs/{$optimizedId}")->assertForbidden();
        $this->withHeaders($otherHeaders)->putJson("/api/optimized-cvs/{$optimizedId}", ['title' => 'Hacked'])->assertForbidden();
        $this->withHeaders($otherHeaders)->get("/api/optimized-cvs/{$optimizedId}/export-pdf")->assertForbidden();
        $this->withHeaders($otherHeaders)->postJson("/api/cvs/{$cv->id}/ai-extract")->assertForbidden();
    }
}
