<?php

namespace Tests\Feature;

use App\Models\UserCvDocument;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class CvManagementTest extends TestCase
{
    use RefreshDatabase;

    private const WS_OWNER = 'ws-owner-1111';

    private const WS_OTHER = 'ws-other-2222';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    private function makeValidDocxUploadedFile(string $filename, string $text): UploadedFile
    {
        $tempPath = tempnam(sys_get_temp_dir(), 'docx_test_').'.docx';
        $zip = new ZipArchive;
        $zip->open($tempPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $xml = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
            .'<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main">'
            .'<w:body><w:p><w:r><w:t>'.htmlspecialchars($text, ENT_XML1).'</w:t></w:r></w:p></w:body>'
            .'</w:document>';
        $zip->addFromString('word/document.xml', $xml);
        $zip->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"></Types>');
        $zip->close();

        return new UploadedFile(
            $tempPath,
            $filename,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true
        );
    }

    public function test_workspace_can_upload_valid_docx_extract_text_edit_structured_data_download_and_delete(): void
    {
        $headers = ['X-Workspace-Id' => self::WS_OWNER];
        $file = $this->makeValidDocxUploadedFile(
            'nadia_cv.docx',
            'Nadia Putri nadia@example.com 081234567890 Laravel React MySQL'
        );

        $upload = $this->withHeaders($headers)->postJson('/api/cvs', [
            'title' => 'CV Backend Nadia',
            'file' => $file,
        ]);

        $upload->assertCreated()
            ->assertJsonPath('data.title', 'CV Backend Nadia')
            ->assertJsonPath('data.extraction_status', 'parsed')
            ->assertJsonPath('data.extracted_data.personal_info.email', 'nadia@example.com');

        $cvId = $upload->json('data.id');
        $cvRecord = UserCvDocument::findOrFail($cvId);
        Storage::disk('local')->assertExists($cvRecord->stored_path);

        // Update structured sections including Editorial Serif fields (headline, skill_groups, currently_learning)
        $update = $this->withHeaders($headers)->putJson("/api/cvs/{$cvId}", [
            'title' => 'CV Backend Nadia v2',
            'is_confirmed' => true,
            'personal_info' => [
                'full_name' => 'Nadia Putri',
                'headline' => 'Backend Developer • DevOps Enthusiast',
                'email' => 'nadia@example.com',
                'phone' => '081234567890',
                'location' => 'Jakarta',
            ],
            'professional_summary' => 'Backend developer berpengalaman dengan Laravel dan MySQL.',
            'skill_groups' => [
                ['category' => 'Programming Languages', 'items' => ['PHP', 'JavaScript']],
                ['category' => 'Backend & Frameworks', 'items' => ['Laravel', 'REST API']],
            ],
            'education' => [
                ['institution' => 'Universitas Indonesia', 'degree' => 'S1', 'field_of_study' => 'Ilmu Komputer', 'period' => '2021-2025'],
            ],
            'work_experience' => [
                ['company' => 'PT Digital', 'role' => 'Backend Developer', 'period' => '2025-Sekarang', 'description' => 'Membangun REST API'],
            ],
            'internship_experience' => [],
            'projects' => [
                [
                    'name' => 'API Gateway',
                    'tech_stack' => 'Laravel, MySQL',
                    'client_or_type' => 'Client: PT Digital',
                    'url_label' => 'Source',
                    'url' => 'https://github.com/nadia/api-gateway',
                    'description' => 'Membangun layanan gateway API terpusat.',
                ],
            ],
            'organizations' => [],
            'technical_skills' => ['PHP', 'Laravel', 'MySQL'],
            'soft_skills' => ['Komunikasi', 'Problem Solving'],
            'certifications' => [],
            'currently_learning' => ['Docker & Kubernetes fundamentals', 'CI/CD with GitHub Actions'],
        ]);

        $update->assertOk()
            ->assertJsonPath('data.title', 'CV Backend Nadia v2')
            ->assertJsonPath('data.is_confirmed', true)
            ->assertJsonPath('data.extracted_data.personal_info.headline', 'Backend Developer • DevOps Enthusiast')
            ->assertJsonPath('data.extracted_data.skill_groups.0.category', 'Programming Languages')
            ->assertJsonPath('data.extracted_data.currently_learning.0', 'Docker & Kubernetes fundamentals')
            ->assertJsonPath('data.extracted_data.technical_skills.1', 'Laravel');

        // Download private file
        $this->withHeaders($headers)
            ->get("/api/cvs/{$cvId}/download")
            ->assertOk();

        // Delete removes DB record and private file
        $this->withHeaders($headers)
            ->deleteJson("/api/cvs/{$cvId}")
            ->assertOk();

        $this->assertDatabaseMissing('user_cv_documents', ['id' => $cvId]);
        Storage::disk('local')->assertMissing($cvRecord->stored_path);
    }

    public function test_unreadable_pdf_falls_back_gracefully_for_manual_completion(): void
    {
        $fakePdf = UploadedFile::fake()->create('scanned_cv.pdf', 120, 'application/pdf');

        $response = $this->withHeaders(['X-Workspace-Id' => self::WS_OWNER])->postJson('/api/cvs', [
            'title' => 'CV Scan',
            'file' => $fakePdf,
        ]);

        $response->assertCreated()
            ->assertJsonPath('data.extraction_status', 'failed')
            ->assertJsonPath('data.is_confirmed', false);

        $this->assertNotNull($response->json('data.extraction_error'));
    }

    public function test_invalid_file_format_is_rejected(): void
    {
        $invalidFile = UploadedFile::fake()->create('script.txt', 10, 'text/plain');

        $this->withHeaders(['X-Workspace-Id' => self::WS_OWNER])->postJson('/api/cvs', [
            'file' => $invalidFile,
        ])->assertUnprocessable()
            ->assertJsonValidationErrors(['file']);
    }

    public function test_strict_cv_isolation_blocks_other_workspaces(): void
    {
        $ownerHeaders = ['X-Workspace-Id' => self::WS_OWNER];
        $otherHeaders = ['X-Workspace-Id' => self::WS_OTHER];

        $file = $this->makeValidDocxUploadedFile('private_cv.docx', 'Private CV Content');
        $upload = $this->withHeaders($ownerHeaders)->postJson('/api/cvs', [
            'title' => 'Owner Private CV',
            'file' => $file,
        ])->assertCreated();

        $cvId = $upload->json('data.id');

        // Another workspace does not see the CV in list and cannot view, update, download, or delete
        $this->withHeaders($otherHeaders)->getJson('/api/cvs')->assertOk()->assertJsonCount(0, 'data');
        $this->withHeaders($otherHeaders)->getJson("/api/cvs/{$cvId}")->assertForbidden();
        $this->withHeaders($otherHeaders)->putJson("/api/cvs/{$cvId}", ['title' => 'Hacked'])->assertForbidden();
        $this->withHeaders($otherHeaders)->get("/api/cvs/{$cvId}/download")->assertForbidden();
        $this->withHeaders($otherHeaders)->deleteJson("/api/cvs/{$cvId}")->assertForbidden();
    }
}
