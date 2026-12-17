<?php

namespace App\Services\Ai;

use App\Exceptions\AiServiceException;
use App\Models\JobPosting;
use App\Models\OptimizedCv;
use App\Models\UserCvDocument;
use App\Services\Ai\Contracts\AiProviderInterface;
use Illuminate\Support\Facades\Storage;

/**
 * Token-efficient BYOK AI Service Layer (single-call analysis, compacted payloads, capped output tokens).
 */
class AiCvService
{
    public function __construct(
        private readonly AiProviderInterface $provider
    ) {}

    /**
     * Verify any user-supplied AI API key with a tiny JSON ping (~20 tokens).
     *
     * @return array{valid: bool, provider: string, provider_label: string, model: string, latency_ms: int}
     */
    public function verifyKey(?string $apiKey, ?string $provider = null, ?string $baseUrl = null): array
    {
        $result = $this->provider->generateJson(
            'Reply only JSON: {"ok":true}',
            '{"ping":1}',
            [
                'api_key' => $apiKey,
                'provider' => $provider,
                'base_url' => $baseUrl,
                'temperature' => 0.0,
                'max_tokens' => 32,
            ]
        );

        $resolvedProvider = (string) ($result['provider'] ?? 'ai');

        return [
            'valid' => true,
            'provider' => $resolvedProvider,
            'provider_label' => UniversalAiProvider::labelFor($resolvedProvider),
            'model' => (string) ($result['model'] ?? ''),
            'latency_ms' => (int) ($result['latency_ms'] ?? 0),
        ];
    }

    /**
     * 1. Extract structured CV information (text or multimodal PDF).
     *
     * @param  array{api_key?: ?string, provider?: ?string, base_url?: ?string}  $aiConfig
     * @return array{structured: array<string, mixed>, raw_text: ?string, model: string}
     */
    public function extractCvInformation(UserCvDocument $cvDocument, array $aiConfig = []): array
    {
        $systemPrompt = <<<'PROMPT'
Ekstrak data CV ke JSON valid. Hanya ambil fakta nyata di dokumen, jangan mengarang apapun. Kosongkan field yang tidak ada ("" atau []). Kelompokkan skill teknis ke skill_groups dan daftarkan juga di technical_skills.
Skema JSON:
{"raw_text":"","personal_info":{"full_name":"","headline":"","email":"","phone":"","location":"","linkedin_url":"","github_url":"","portfolio_url":""},"professional_summary":"","skill_groups":[{"category":"","items":[""]}],"education":[{"institution":"","degree":"","field_of_study":"","period":"","gpa":"","notes":""}],"work_experience":[{"company":"","role":"","location":"","period":"","description":""}],"internship_experience":[{"company":"","role":"","period":"","description":""}],"projects":[{"name":"","role":"","tech_stack":"","client_or_type":"","url_label":"Source","url":"","description":""}],"organizations":[{"name":"","role":"","period":"","description":""}],"technical_skills":[""],"soft_skills":[""],"certifications":[{"name":"","issuer":"","year":"","credential_url":""}],"currently_learning":[""]}
PROMPT;

        $options = $this->buildAiOptions($aiConfig, 0.1, 2400);
        $rawText = $this->collapseWhitespace((string) $cvDocument->raw_extracted_text);

        if ($rawText !== '') {
            $userPrompt = "Ekstrak teks CV berikut:\n".mb_substr($rawText, 0, 8000);
        } elseif ($cvDocument->file_extension === 'pdf' && Storage::disk($cvDocument->disk)->exists($cvDocument->stored_path)) {
            $bytes = Storage::disk($cvDocument->disk)->get($cvDocument->stored_path);
            if (strlen($bytes) > 4_500_000) {
                throw new AiServiceException('Ukuran file PDF terlalu besar untuk ekstraksi AI (maks. 4.5 MB).', 422);
            }
            $options['inline_file'] = [
                'mime_type' => 'application/pdf',
                'data_base64' => base64_encode($bytes),
            ];
            $userPrompt = 'Baca PDF CV terlampir dan ekstrak ke JSON sesuai skema (+ raw_text). Jangan mengarang fakta.';
        } else {
            throw new AiServiceException('Dokumen tidak memiliki teks yang dapat diekstrak. Silakan isi data CV secara manual terlebih dahulu.', 422);
        }

        $result = $this->provider->generateJson($systemPrompt, $userPrompt, $options);
        $data = $result['data'];

        return [
            'structured' => $this->normalizeStructuredCv($data),
            'raw_text' => is_string($data['raw_text'] ?? null) && trim($data['raw_text']) !== ''
                ? trim($data['raw_text'])
                : null,
            'model' => $result['model'],
        ];
    }

    /**
     * 2. Combined Single-Call Evidence-Based Analysis (Job Requirements + CV Matching + Gap & Recommendations).
     * Replaces 3 sequential LLM calls with 1 compact JSON call (~70% fewer tokens and 3x fewer API requests).
     *
     * @param  array<string, mixed>  $cvPayload
     * @param  array<string, mixed>|null  $cachedRequirements
     * @param  array{api_key?: ?string, provider?: ?string, base_url?: ?string}  $aiConfig
     * @return array{
     *   requirements: array<string, mixed>,
     *   summary: string,
     *   matching_results: array<int, array<string, mixed>>,
     *   gap_summary: array<string, mixed>,
     *   recommendations: array<int, array<string, mixed>>,
     *   model: string
     * }
     */
    public function analyzeCvForJob(
        array $cvPayload,
        JobPosting $jobPosting,
        ?array $cachedRequirements = null,
        array $aiConfig = []
    ): array {
        $systemPrompt = <<<'PROMPT'
Anda adalah sistem Evidence-Based CV Analysis. Prinsip: "Sesuaikan CV dengan pekerjaan yang dituju, tanpa mengarang pengalaman."
Tugas (dalam 1 respons JSON Bahasa Indonesia yang ringkas, aktif, konkret, bebas klise AI):
1. job_requirements: ekstrak persyaratan utama lowongan (maks 8 required_skills, 5 preferred_skills, 5 responsibilities).
2. matching_results: 6-10 persyaratan paling penting dibandingkan dengan bukti nyata di CV.
   - category wajib: "required_skills"|"preferred_skills"|"experience"|"education_qualifications"
   - match_status wajib: "SUPPORTED"|"PARTIALLY SUPPORTED"|"NOT FOUND"|"NEEDS CONFIRMATION"
   - Jangan menyimpulkan pengguna tidak punya skill jika NOT FOUND; isi cv_evidence & cv_section dengan null jika NOT FOUND.
   - explanation & recommendation cukup 1 kalimat pendek.
3. gap_summary: 2-3 poin singkat per daftar (strengths, key_gaps, confirmation_needed).
4. recommendations: 3-5 saran perbaikan paling berdampak berbasis bukti CV atau gap nyata. Jika perlu informasi tambahan, set needs_user_confirmation=true dan tulis confirmation_question. Sertakan juga suggested_answers (2 contoh jawaban/detail singkat siap klik, maks 18 kata tiap opsi, jujur berdasar bukti CV atau pola konkret tanpa mengarang perusahaan/angka palsu).
   - category: "experience_clarification"|"highlight_project"|"missing_skill"|"generic_description"|"incomplete_section"|"summary_adjustment"|"reordering"
   - priority: "high"|"medium"|"low"

Skema JSON wajib:
{"job_requirements":{"role_category":"","required_skills":[""],"preferred_skills":[""],"technical_qualifications":[""],"educational_requirements":[""],"work_experience_requirements":[""],"responsibilities":[""]},"summary":"2 kalimat objektif","matching_results":[{"category":"","requirement_name":"","match_status":"","cv_evidence":null,"cv_section":null,"explanation":"","recommendation":""}],"gap_summary":{"strengths":[""],"key_gaps":[""],"confirmation_needed":[""]},"recommendations":[{"category":"","priority":"high","title":"","reason":"","evidence_reference":null,"suggested_action":"","needs_user_confirmation":false,"confirmation_question":null,"suggested_answers":["",""]}]}
PROMPT;

        $jobInput = $this->compactPayload([
            'job_title' => $jobPosting->job_title,
            'company_name' => $jobPosting->company_name,
            'employment_type' => $jobPosting->employment_type,
            'job_description' => $cachedRequirements
                ? mb_substr($this->collapseWhitespace((string) $jobPosting->job_description), 0, 1200)
                : mb_substr($this->collapseWhitespace((string) $jobPosting->job_description), 0, 4000),
            'cached_requirements' => $cachedRequirements,
            'required_skills_hint' => $jobPosting->required_skills,
            'preferred_skills_hint' => $jobPosting->preferred_skills,
        ]);

        $inputJson = json_encode([
            'cv' => $this->compactPayload($cvPayload),
            'job' => $jobInput,
        ], JSON_UNESCAPED_UNICODE);

        $userPrompt = "Analisis kecocokan CV terhadap lowongan berikut dalam JSON:\n{$inputJson}";

        $result = $this->provider->generateJson(
            $systemPrompt,
            $userPrompt,
            $this->buildAiOptions($aiConfig, 0.15, 2400)
        );
        $data = $result['data'];

        $rawReqs = is_array($data['job_requirements'] ?? null) ? $data['job_requirements'] : ($cachedRequirements ?? []);
        $requirements = [
            'role_category' => trim((string) ($rawReqs['role_category'] ?? $jobPosting->job_title)),
            'required_skills' => $this->normalizeStringList($rawReqs['required_skills'] ?? []),
            'preferred_skills' => $this->normalizeStringList($rawReqs['preferred_skills'] ?? []),
            'technical_qualifications' => $this->normalizeStringList($rawReqs['technical_qualifications'] ?? []),
            'educational_requirements' => $this->normalizeStringList($rawReqs['educational_requirements'] ?? []),
            'work_experience_requirements' => $this->normalizeStringList($rawReqs['work_experience_requirements'] ?? []),
            'responsibilities' => $this->normalizeStringList($rawReqs['responsibilities'] ?? []),
        ];

        $matchingResults = $this->normalizeMatchingResults($data['matching_results'] ?? []);
        if (empty($matchingResults)) {
            throw new AiServiceException('Hasil pencocokan AI tidak memuat daftar persyaratan. Silakan coba lagi.', 502);
        }

        $recommendations = $this->normalizeRecommendations($data['recommendations'] ?? []);
        $gapSummary = [
            'strengths' => $this->normalizeStringList($data['gap_summary']['strengths'] ?? []),
            'key_gaps' => $this->normalizeStringList($data['gap_summary']['key_gaps'] ?? []),
            'confirmation_needed' => $this->normalizeStringList($data['gap_summary']['confirmation_needed'] ?? []),
        ];

        return [
            'requirements' => $requirements,
            'summary' => trim((string) ($data['summary'] ?? '')),
            'matching_results' => $matchingResults,
            'gap_summary' => $gapSummary,
            'recommendations' => $recommendations,
            'model' => $result['model'],
        ];
    }

    /**
     * 2b. On-demand ultra-compact AI answer suggestions for a specific recommendation (~200 tokens).
     *
     * @param  array<string, mixed>  $cvPayload
     * @param  array<string, mixed>  $recommendationContext
     * @param  array{api_key?: ?string, provider?: ?string, base_url?: ?string}  $aiConfig
     * @return array{suggested_answers: array<int, string>, model: string}
     */
    public function suggestRecommendationAnswers(
        array $cvPayload,
        string $jobTitle,
        array $recommendationContext,
        ?string $currentDraft = null,
        array $aiConfig = []
    ): array {
        $systemPrompt = <<<'PROMPT'
Buat 3 opsi draf jawaban/detail singkat (Bahasa Indonesia, maks 22 kata per opsi) untuk kolom jawaban rekomendasi CV.
Aturan ketat:
1. Berdasar fakta nyata di CV pengguna atau pola kalimat jujur yang bisa langsung dipakai/disesuaikan pengguna.
2. Dilarang mengarang nama perusahaan, jabatan, sertifikasi, atau angka palsu.
3. Jika user_draft diisi, perhalus dan buat variasi yang lebih konkret dan siap masuk CV.
4. Gaya bahasa langsung, aktif, bebas klise AI.
Balas HANYA JSON: {"suggested_answers":["opsi 1","opsi 2","opsi 3"]}
PROMPT;

        // Send only compact CV highlights to keep prompt tiny
        $compactCv = $this->compactPayload([
            'summary' => mb_substr((string) ($cvPayload['professional_summary'] ?? ''), 0, 400),
            'skills' => array_slice($cvPayload['technical_skills'] ?? [], 0, 15),
            'work' => array_slice($cvPayload['work_experience'] ?? [], 0, 3),
            'projects' => array_slice($cvPayload['projects'] ?? [], 0, 3),
            'raw_text' => isset($cvPayload['raw_text']) ? mb_substr((string) $cvPayload['raw_text'], 0, 1200) : null,
        ]);

        $inputJson = json_encode($this->compactPayload([
            'target_job' => $jobTitle,
            'recommendation' => $recommendationContext,
            'user_draft' => $currentDraft,
            'cv' => $compactCv,
        ]), JSON_UNESCAPED_UNICODE);

        $result = $this->provider->generateJson(
            $systemPrompt,
            "Buat 3 opsi jawaban singkat untuk rekomendasi ini:\n{$inputJson}",
            $this->buildAiOptions($aiConfig, 0.25, 320)
        );

        $answers = array_slice(
            $this->normalizeStringList($result['data']['suggested_answers'] ?? []),
            0,
            3
        );

        if (empty($answers)) {
            throw new AiServiceException('AI belum dapat menghasilkan rekomendasi jawaban. Silakan coba lagi.', 502);
        }

        return [
            'suggested_answers' => $answers,
            'model' => $result['model'],
        ];
    }

    /**
     * 3. Optimize CV content into the structured Editorial Serif CV format.
     *
     * @param  array<string, mixed>  $cvPayload
     * @param  array<string, mixed>  $jobSummary
     * @param  array<int, array<string, mixed>>  $matchingResults
     * @param  array<int, array<string, mixed>>  $recommendations
     * @param  array<int, array<string, mixed>>  $selectedRecommendations
     * @param  array{api_key?: ?string, provider?: ?string, base_url?: ?string}  $aiConfig
     * @return array<string, mixed>
     */
    public function optimizeCvContent(
        array $cvPayload,
        array $jobSummary,
        array $matchingResults,
        array $recommendations,
        array $selectedRecommendations = [],
        array $aiConfig = []
    ): array {
        $systemPrompt = <<<'PROMPT'
Anda editor CV berbasis bukti untuk format Editorial Serif ATS.
Aturan:
1. Perbaiki penyampaian dan urutan fakta yang SUDAH ADA di CV asli.
2. Untuk user_selected_recommendations: WAJIB terapkan setiap item ke bagian CV yang relevan. Gunakan user_note jika diisi; jika kosong terapkan arah suggested_action tanpa mengarang perusahaan, jabatan, sertifikasi, atau angka fiktif. Catat di change_highlights.
3. Di luar CV asli dan user_selected_recommendations, dilarang mengarang pengalaman, proyek, sertifikasi, skill baru, atau angka palsu.
4. Kelompokkan technical_skills yang ada ke skill_groups (misal: Programming Languages, Backend & Frameworks, Database, Tools).
5. Tulis description (work_experience, internship_experience, projects) dan notes (education) dalam poin berbaris baru (\n) diawali "- ".
6. Isi personal_info.headline singkat sesuai peran nyata di CV.
7. Gaya bahasa ringkas, kata kerja aktif, bebas klise AI dan em-dash berlebih.

Skema JSON wajib:
{"optimized_content":{"personal_info":{"full_name":"","headline":"","email":"","phone":"","location":"","linkedin_url":"","github_url":"","portfolio_url":""},"professional_summary":"","skill_groups":[{"category":"","items":[""]}],"education":[{"institution":"","degree":"","field_of_study":"","period":"","gpa":"","notes":""}],"work_experience":[{"company":"","role":"","location":"","period":"","description":""}],"internship_experience":[{"company":"","role":"","period":"","description":""}],"projects":[{"name":"","role":"","tech_stack":"","client_or_type":"","url_label":"Source","url":"","description":""}],"organizations":[{"name":"","role":"","period":"","description":""}],"technical_skills":[""],"soft_skills":[""],"certifications":[{"name":"","issuer":"","year":"","credential_url":""}],"currently_learning":[""]},"section_order":["professional_summary","technical_skills","projects","work_experience","internship_experience","education","currently_learning","certifications","organizations","soft_skills"],"change_highlights":[{"section":"","what_changed":"","why":""}],"clarification_questions":[""]}
PROMPT;

        // Compact matching & recommendation inputs to save prompt tokens
        $compactMatching = array_values(array_map(fn ($r) => [
            'req' => $r['requirement_name'] ?? '',
            'status' => $r['match_status'] ?? '',
        ], array_slice($matchingResults, 0, 12)));

        $compactRecommendations = empty($selectedRecommendations)
            ? array_values(array_map(fn ($r) => [
                'title' => $r['title'] ?? '',
                'action' => $r['suggested_action'] ?? '',
            ], array_slice($recommendations, 0, 5)))
            : [];

        $inputJson = json_encode($this->compactPayload([
            'original_cv' => $cvPayload,
            'target_job' => [
                'job_title' => $jobSummary['job_title'] ?? '',
                'company_name' => $jobSummary['company_name'] ?? null,
                'job_description' => mb_substr($this->collapseWhitespace((string) ($jobSummary['job_description'] ?? '')), 0, 2200),
            ],
            'matching_summary' => $compactMatching,
            'priority_hints' => $compactRecommendations,
            'user_selected_recommendations' => $selectedRecommendations,
        ]), JSON_UNESCAPED_UNICODE);

        $userPrompt = empty($selectedRecommendations)
            ? "Optimalkan penyajian CV sesuai lowongan tanpa mengarang pengalaman baru:\n{$inputJson}"
            : "Optimalkan CV sesuai lowongan DAN wajib terapkan semua user_selected_recommendations:\n{$inputJson}";

        $result = $this->provider->generateJson(
            $systemPrompt,
            $userPrompt,
            $this->buildAiOptions($aiConfig, 0.2, 3200)
        );
        $data = $result['data'];

        if (! isset($data['optimized_content']) || ! is_array($data['optimized_content'])) {
            throw new AiServiceException('AI tidak mengembalikan struktur konten CV yang valid.', 502);
        }

        $validSections = OptimizedCv::DEFAULT_SECTION_ORDER;
        $requestedOrder = array_values(array_intersect(
            is_array($data['section_order'] ?? null) ? $data['section_order'] : [],
            $validSections
        ));
        foreach ($validSections as $section) {
            if (! in_array($section, $requestedOrder, true)) {
                $requestedOrder[] = $section;
            }
        }

        $highlights = [];
        foreach ($data['change_highlights'] ?? [] as $item) {
            if (! is_array($item) || empty($item['what_changed'])) {
                continue;
            }
            $highlights[] = [
                'section' => (string) ($item['section'] ?? 'Umum'),
                'what_changed' => trim((string) $item['what_changed']),
                'why' => trim((string) ($item['why'] ?? '')),
            ];
        }

        return [
            'optimized_content' => $this->normalizeStructuredCv($data['optimized_content']),
            'section_order' => $requestedOrder,
            'change_highlights' => $highlights,
            'clarification_questions' => $this->normalizeStringList($data['clarification_questions'] ?? []),
            'model' => $result['model'],
        ];
    }

    /**
     * @param  array{api_key?: ?string, provider?: ?string, base_url?: ?string}  $aiConfig
     * @return array<string, mixed>
     */
    private function buildAiOptions(array $aiConfig, float $temperature, int $maxTokens): array
    {
        return [
            'api_key' => $aiConfig['api_key'] ?? null,
            'provider' => $aiConfig['provider'] ?? null,
            'base_url' => $aiConfig['base_url'] ?? null,
            'temperature' => $temperature,
            'max_tokens' => $maxTokens,
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function normalizeMatchingResults(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $allowedCategories = ['required_skills', 'preferred_skills', 'experience', 'education_qualifications'];
        $allowedStatuses = ['SUPPORTED', 'PARTIALLY SUPPORTED', 'NOT FOUND', 'NEEDS CONFIRMATION'];

        $normalized = [];
        foreach ($items as $index => $item) {
            if (! is_array($item) || empty($item['requirement_name'])) {
                continue;
            }
            $category = in_array($item['category'] ?? '', $allowedCategories, true)
                ? $item['category']
                : 'required_skills';
            $status = strtoupper(trim((string) ($item['match_status'] ?? 'NOT FOUND')));
            if (! in_array($status, $allowedStatuses, true)) {
                $status = 'NEEDS CONFIRMATION';
            }

            $normalized[] = [
                'category' => $category,
                'requirement_name' => mb_substr(trim((string) $item['requirement_name']), 0, 255),
                'match_status' => $status,
                'cv_evidence' => ! empty($item['cv_evidence']) ? trim((string) $item['cv_evidence']) : null,
                'cv_section' => ! empty($item['cv_section']) ? mb_substr(trim((string) $item['cv_section']), 0, 100) : null,
                'explanation' => trim((string) ($item['explanation'] ?? '')),
                'recommendation' => trim((string) ($item['recommendation'] ?? '')),
                'sort_order' => $index + 1,
            ];
        }

        return $normalized;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function normalizeRecommendations(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        $allowedPriorities = ['high', 'medium', 'low'];
        $recommendations = [];

        foreach ($items as $item) {
            if (! is_array($item) || empty($item['title']) || empty($item['suggested_action'])) {
                continue;
            }
            $priority = strtolower((string) ($item['priority'] ?? 'medium'));
            if (! in_array($priority, $allowedPriorities, true)) {
                $priority = 'medium';
            }

            $recommendations[] = [
                'category' => mb_substr((string) ($item['category'] ?? 'experience_clarification'), 0, 60),
                'priority' => $priority,
                'title' => mb_substr(trim((string) $item['title']), 0, 200),
                'reason' => trim((string) ($item['reason'] ?? '')),
                'evidence_reference' => ! empty($item['evidence_reference']) ? trim((string) $item['evidence_reference']) : null,
                'suggested_action' => trim((string) $item['suggested_action']),
                'needs_user_confirmation' => (bool) ($item['needs_user_confirmation'] ?? false),
                'confirmation_question' => ! empty($item['confirmation_question']) ? trim((string) $item['confirmation_question']) : null,
                'suggested_answers' => array_slice($this->normalizeStringList($item['suggested_answers'] ?? []), 0, 3),
            ];
        }

        return $recommendations;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizeStructuredCv(array $data): array
    {
        $personal = is_array($data['personal_info'] ?? null) ? $data['personal_info'] : [];

        $skillGroups = [];
        foreach ($data['skill_groups'] ?? [] as $group) {
            if (! is_array($group) || empty($group['category'])) {
                continue;
            }
            $items = $this->normalizeStringList($group['items'] ?? []);
            if (! empty($items)) {
                $skillGroups[] = [
                    'category' => trim((string) $group['category']),
                    'items' => $items,
                ];
            }
        }

        return [
            'personal_info' => [
                'full_name' => trim((string) ($personal['full_name'] ?? '')),
                'headline' => trim((string) ($personal['headline'] ?? '')),
                'email' => trim((string) ($personal['email'] ?? '')),
                'phone' => trim((string) ($personal['phone'] ?? '')),
                'location' => trim((string) ($personal['location'] ?? '')),
                'linkedin_url' => trim((string) ($personal['linkedin_url'] ?? '')),
                'github_url' => trim((string) ($personal['github_url'] ?? '')),
                'portfolio_url' => trim((string) ($personal['portfolio_url'] ?? '')),
            ],
            'professional_summary' => trim((string) ($data['professional_summary'] ?? '')),
            'skill_groups' => $skillGroups,
            'education' => is_array($data['education'] ?? null) ? array_values($data['education']) : [],
            'work_experience' => is_array($data['work_experience'] ?? null) ? array_values($data['work_experience']) : [],
            'internship_experience' => is_array($data['internship_experience'] ?? null) ? array_values($data['internship_experience']) : [],
            'projects' => is_array($data['projects'] ?? null) ? array_values($data['projects']) : [],
            'organizations' => is_array($data['organizations'] ?? null) ? array_values($data['organizations']) : [],
            'technical_skills' => $this->normalizeStringList($data['technical_skills'] ?? []),
            'soft_skills' => $this->normalizeStringList($data['soft_skills'] ?? []),
            'certifications' => is_array($data['certifications'] ?? null) ? array_values($data['certifications']) : [],
            'currently_learning' => $this->normalizeStringList($data['currently_learning'] ?? []),
        ];
    }

    /**
     * Recursively strip empty strings, nulls, and empty arrays to reduce JSON token size.
     *
     * @param  array<string|int, mixed>  $data
     * @return array<string|int, mixed>
     */
    private function compactPayload(array $data): array
    {
        $isList = array_is_list($data);
        $result = [];

        foreach ($data as $key => $value) {
            if ($value === null) {
                continue;
            }
            if (is_string($value)) {
                $trimmed = trim($value);
                if ($trimmed === '') {
                    continue;
                }
                $value = $trimmed;
            } elseif (is_array($value)) {
                $value = $this->compactPayload($value);
                if (empty($value)) {
                    continue;
                }
            }

            if ($isList) {
                $result[] = $value;
            } else {
                $result[$key] = $value;
            }
        }

        return $result;
    }

    private function collapseWhitespace(string $text): string
    {
        $normalized = preg_replace("/\r\n|\r/", "\n", $text) ?? $text;
        $normalized = preg_replace('/[ \t]+/', ' ', $normalized) ?? $normalized;
        $normalized = preg_replace("/\n{3,}/", "\n\n", $normalized) ?? $normalized;

        return trim($normalized);
    }

    /**
     * @return array<int, string>
     */
    private function normalizeStringList(mixed $items): array
    {
        if (! is_array($items)) {
            return [];
        }

        return array_values(array_unique(array_filter(array_map(
            fn ($item) => is_string($item) ? trim($item) : '',
            $items
        ))));
    }
}
