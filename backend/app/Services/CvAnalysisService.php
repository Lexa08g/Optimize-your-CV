<?php

namespace App\Services;

use App\Models\CvAnalysis;
use App\Models\CvMatchingResult;
use App\Models\CvRecommendation;
use App\Models\JobPosting;
use App\Models\JobRequirement;
use App\Models\UserCvDocument;
use App\Services\Ai\AiCvService;
use App\Services\Ai\CompatibilityScoreService;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CvAnalysisService
{
    public function __construct(
        private readonly AiCvService $aiCvService,
        private readonly CompatibilityScoreService $scoreService
    ) {}

    /**
     * @param  array{api_key?: ?string, provider?: ?string, base_url?: ?string}  $aiConfig
     */
    public function extractCvWithAi(UserCvDocument $cvDocument, array $aiConfig = []): UserCvDocument
    {
        $result = $this->aiCvService->extractCvInformation($cvDocument, $aiConfig);

        DB::transaction(function () use ($cvDocument, $result): void {
            $docUpdate = [
                'extraction_status' => 'parsed',
                'extraction_error' => null,
            ];
            if (! empty($result['raw_text']) && trim((string) $cvDocument->raw_extracted_text) === '') {
                $docUpdate['raw_extracted_text'] = $result['raw_text'];
            }
            $cvDocument->update($docUpdate);

            $cvDocument->extractedData()->updateOrCreate(
                ['cv_document_id' => $cvDocument->id],
                $result['structured']
            );
        });

        return $cvDocument->fresh()->load('extractedData');
    }

    /**
     * Single-call Evidence-Based CV Analysis to minimize token consumption and API failures.
     *
     * @param  array{api_key?: ?string, provider?: ?string, base_url?: ?string}  $aiConfig
     */
    public function analyze(
        string $workspaceId,
        UserCvDocument $cvDocument,
        JobPosting $jobPosting,
        array $aiConfig = []
    ): CvAnalysis {
        $cvDocument->load('extractedData');
        $cvPayload = $this->buildCvEvidencePayload($cvDocument);

        if ($this->isCvPayloadEmpty($cvPayload)) {
            throw ValidationException::withMessages([
                'cv_document_id' => ['CV yang dipilih belum memiliki informasi teks maupun data terstruktur. Silakan lengkapi data CV terlebih dahulu.'],
            ]);
        }

        // Reuse cached JobRequirement when job posting has not changed
        $existingRequirement = $jobPosting->latestRequirement;
        $cachedRequirements = null;
        if ($existingRequirement && ! $existingRequirement->updated_at->lt($jobPosting->updated_at)) {
            $cachedRequirements = [
                'role_category' => $existingRequirement->role_category,
                'required_skills' => $existingRequirement->required_skills ?? [],
                'preferred_skills' => $existingRequirement->preferred_skills ?? [],
                'technical_qualifications' => $existingRequirement->technical_qualifications ?? [],
                'educational_requirements' => $existingRequirement->educational_requirements ?? [],
                'work_experience_requirements' => $existingRequirement->work_experience_requirements ?? [],
                'responsibilities' => $existingRequirement->responsibilities ?? [],
            ];
        }

        // ONE single compact AI call instead of 3 sequential calls
        $aiOutput = $this->aiCvService->analyzeCvForJob(
            cvPayload: $cvPayload,
            jobPosting: $jobPosting,
            cachedRequirements: $cachedRequirements,
            aiConfig: $aiConfig
        );

        $scoreData = $this->scoreService->calculate($aiOutput['matching_results']);

        $analysis = DB::transaction(function () use (
            $workspaceId,
            $cvDocument,
            $jobPosting,
            $existingRequirement,
            $cachedRequirements,
            $aiOutput,
            $scoreData
        ): CvAnalysis {
            $jobRequirement = $cachedRequirements && $existingRequirement
                ? $existingRequirement
                : JobRequirement::create([
                    'job_posting_id' => $jobPosting->id,
                    ...$aiOutput['requirements'],
                    'raw_ai_response' => $aiOutput['requirements'],
                    'model_used' => $aiOutput['model'],
                ]);

            $analysis = CvAnalysis::create([
                'workspace_id' => $workspaceId,
                'cv_document_id' => $cvDocument->id,
                'job_posting_id' => $jobPosting->id,
                'job_requirement_id' => $jobRequirement->id,
                'status' => 'completed',
                'compatibility_score' => $scoreData['compatibility_score'],
                'score_breakdown' => [
                    'categories' => $scoreData['score_breakdown'],
                    'methodology_note' => $scoreData['methodology_note'],
                ],
                'scoring_weights' => $scoreData['scoring_weights'],
                'summary' => $aiOutput['summary'],
                'gap_summary' => $aiOutput['gap_summary'],
                'model_used' => $aiOutput['model'],
            ]);

            foreach ($aiOutput['matching_results'] as $item) {
                CvMatchingResult::create([
                    'cv_analysis_id' => $analysis->id,
                    ...$item,
                ]);
            }

            foreach ($aiOutput['recommendations'] as $rec) {
                CvRecommendation::create([
                    'cv_analysis_id' => $analysis->id,
                    ...$rec,
                ]);
            }

            return $analysis;
        });

        return $analysis->load(['cvDocument', 'jobPosting', 'jobRequirement', 'matchingResults', 'recommendations']);
    }

    /**
     * Generate & cache 3 concise AI-suggested answers for a specific recommendation.
     *
     * @param  array{api_key?: ?string, provider?: ?string, base_url?: ?string}  $aiConfig
     * @return array<int, string>
     */
    public function suggestAnswerForRecommendation(
        CvAnalysis $analysis,
        CvRecommendation $recommendation,
        ?string $currentDraft = null,
        array $aiConfig = []
    ): array {
        $analysis->loadMissing(['cvDocument.extractedData', 'jobPosting']);

        $result = $this->aiCvService->suggestRecommendationAnswers(
            cvPayload: $this->buildCvEvidencePayload($analysis->cvDocument),
            jobTitle: (string) ($analysis->jobPosting?->job_title ?? ''),
            recommendationContext: [
                'title' => $recommendation->title,
                'suggested_action' => $recommendation->suggested_action,
                'confirmation_question' => $recommendation->confirmation_question,
                'evidence_reference' => $recommendation->evidence_reference,
            ],
            currentDraft: $currentDraft,
            aiConfig: $aiConfig
        );

        $recommendation->update([
            'suggested_answers' => $result['suggested_answers'],
        ]);

        return $result['suggested_answers'];
    }

    /**
     * Build a compact CV payload without duplicating thousands of raw-text characters
     * when structured CV sections are already populated.
     *
     * @return array<string, mixed>
     */
    public function buildCvEvidencePayload(UserCvDocument $cvDocument): array
    {
        $extracted = $cvDocument->extractedData;

        $structuredSections = [
            'professional_summary' => trim((string) ($extracted?->professional_summary ?? '')),
            'skill_groups' => $extracted?->skill_groups ?? [],
            'education' => $extracted?->education ?? [],
            'work_experience' => $extracted?->work_experience ?? [],
            'internship_experience' => $extracted?->internship_experience ?? [],
            'projects' => $extracted?->projects ?? [],
            'organizations' => $extracted?->organizations ?? [],
            'technical_skills' => $extracted?->technical_skills ?? [],
            'soft_skills' => $extracted?->soft_skills ?? [],
            'certifications' => $extracted?->certifications ?? [],
            'currently_learning' => $extracted?->currently_learning ?? [],
        ];

        $hasRichStructured = $structuredSections['professional_summary'] !== ''
            || ! empty($structuredSections['work_experience'])
            || ! empty($structuredSections['internship_experience'])
            || ! empty($structuredSections['projects'])
            || ! empty($structuredSections['education']);

        $payload = [
            'title' => $cvDocument->title,
            'personal_info' => $extracted?->personal_info ?? [],
            ...$structuredSections,
        ];

        // Only include raw extracted text when structured sections have not been populated yet
        if (! $hasRichStructured) {
            $raw = preg_replace('/[ \t]+/', ' ', (string) $cvDocument->raw_extracted_text) ?? '';
            $raw = preg_replace("/\n{3,}/", "\n\n", $raw) ?? $raw;
            $payload['raw_text'] = mb_substr(trim($raw), 0, 4500);
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function isCvPayloadEmpty(array $payload): bool
    {
        if (trim((string) ($payload['raw_text'] ?? '')) !== '') {
            return false;
        }
        if (trim((string) ($payload['professional_summary'] ?? '')) !== '') {
            return false;
        }
        foreach (['skill_groups', 'education', 'work_experience', 'internship_experience', 'projects', 'organizations', 'technical_skills', 'soft_skills', 'certifications', 'currently_learning'] as $listField) {
            if (! empty($payload[$listField])) {
                return false;
            }
        }

        return true;
    }
}
