<?php

namespace App\Services;

use App\Models\CvAnalysis;
use App\Models\OptimizedCv;
use App\Models\UserCvDocument;
use App\Services\Ai\AiCvService;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Response;
use Illuminate\Support\Str;

class CvOptimizationService
{
    public function __construct(
        private readonly AiCvService $aiCvService,
        private readonly CvAnalysisService $analysisService
    ) {}

    /**
     * @param  array<int, array{id: int, user_note?: ?string}>  $selectedRecommendationInputs
     * @param  array{api_key?: ?string, model?: ?string}  $aiConfig
     */
    public function optimizeFromAnalysis(
        string $workspaceId,
        CvAnalysis $analysis,
        array $selectedRecommendationInputs = [],
        array $aiConfig = []
    ): OptimizedCv {
        $analysis->load(['cvDocument.extractedData', 'jobPosting', 'matchingResults', 'recommendations']);

        $cvDocument = $analysis->cvDocument;
        $jobPosting = $analysis->jobPosting;
        $originalSnapshot = $this->buildStructuredSnapshot($cvDocument);

        $jobSummary = [
            'job_title' => $jobPosting->job_title,
            'company_name' => $jobPosting->company_name,
            'job_description' => mb_substr((string) $jobPosting->job_description, 0, 8000),
        ];

        $matchingArray = $analysis->matchingResults->map(fn ($r) => [
            'category' => $r->category,
            'requirement_name' => $r->requirement_name,
            'match_status' => $r->match_status,
            'cv_evidence' => $r->cv_evidence,
            'cv_section' => $r->cv_section,
        ])->all();

        $recommendationsArray = $analysis->recommendations->map(fn ($r) => [
            'id' => $r->id,
            'category' => $r->category,
            'priority' => $r->priority,
            'title' => $r->title,
            'suggested_action' => $r->suggested_action,
            'needs_user_confirmation' => $r->needs_user_confirmation,
            'confirmation_question' => $r->confirmation_question,
        ])->all();

        $notesById = [];
        foreach ($selectedRecommendationInputs as $item) {
            if (isset($item['id'])) {
                $notesById[(int) $item['id']] = isset($item['user_note']) ? trim((string) $item['user_note']) : '';
            }
        }

        $selectedRecommendations = $analysis->recommendations
            ->filter(fn ($r) => array_key_exists($r->id, $notesById))
            ->map(fn ($r) => [
                'id' => $r->id,
                'category' => $r->category,
                'title' => $r->title,
                'suggested_action' => $r->suggested_action,
                'confirmation_question' => $r->confirmation_question,
                'user_note' => $notesById[$r->id] !== '' ? $notesById[$r->id] : null,
            ])
            ->values()
            ->all();

        $aiResult = $this->aiCvService->optimizeCvContent(
            cvPayload: $this->analysisService->buildCvEvidencePayload($cvDocument),
            jobSummary: $jobSummary,
            matchingResults: $matchingArray,
            recommendations: $recommendationsArray,
            selectedRecommendations: $selectedRecommendations,
            aiConfig: $aiConfig
        );

        $optimized = OptimizedCv::create([
            'workspace_id' => $workspaceId,
            'cv_document_id' => $cvDocument->id,
            'cv_analysis_id' => $analysis->id,
            'job_posting_id' => $jobPosting->id,
            'title' => Str::limit("{$cvDocument->title} — {$jobPosting->job_title}", 180, ''),
            'template_name' => 'editorial_serif',
            'section_order' => $aiResult['section_order'],
            'hidden_sections' => [],
            'original_snapshot' => $originalSnapshot,
            'optimized_content' => $aiResult['optimized_content'],
            'change_highlights' => $aiResult['change_highlights'],
            'selected_recommendations' => $selectedRecommendations,
            'clarification_questions' => $aiResult['clarification_questions'],
            'model_used' => $aiResult['model'],
        ]);

        return $optimized->load(['cvDocument', 'jobPosting', 'analysis']);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(OptimizedCv $optimizedCv, array $data): OptimizedCv
    {
        $optimizedCv->update($data);

        return $optimizedCv->fresh()->load(['cvDocument', 'jobPosting', 'analysis']);
    }

    public function exportAtsPdf(OptimizedCv $optimizedCv): Response
    {
        $content = $optimizedCv->optimized_content ?? [];
        $sectionOrder = $optimizedCv->section_order ?: OptimizedCv::DEFAULT_SECTION_ORDER;
        $hiddenSections = $optimizedCv->hidden_sections ?? [];
        $template = in_array($optimizedCv->template_name, ['editorial_serif', 'ats_classic', 'ats_modern'], true)
            ? $optimizedCv->template_name
            : 'editorial_serif';

        $pdf = Pdf::loadView('pdf.ats_cv', [
            'title' => $optimizedCv->title,
            'template' => $template,
            'content' => $content,
            'sectionOrder' => $sectionOrder,
            'hiddenSections' => $hiddenSections,
        ])->setPaper('a4', 'portrait');

        $slug = Str::slug($optimizedCv->title) ?: 'cv-ats-friendly';

        return $pdf->download("{$slug}.pdf");
    }

    /**
     * @return array<string, mixed>
     */
    private function buildStructuredSnapshot(UserCvDocument $cvDocument): array
    {
        $extracted = $cvDocument->extractedData;

        return [
            'personal_info' => $extracted?->personal_info ?? [],
            'professional_summary' => $extracted?->professional_summary ?? '',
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
    }
}
