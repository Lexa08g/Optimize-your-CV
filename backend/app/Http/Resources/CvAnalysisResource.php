<?php

namespace App\Http\Resources;

use App\Models\CvAnalysis;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CvAnalysis
 */
class CvAnalysisResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cv_document_id' => $this->cv_document_id,
            'job_posting_id' => $this->job_posting_id,
            'status' => $this->status,
            'compatibility_score' => (float) $this->compatibility_score,
            'scoring_weights' => $this->scoring_weights,
            'score_breakdown' => $this->score_breakdown,
            'summary' => $this->summary,
            'gap_summary' => $this->gap_summary,
            'model_used' => $this->model_used,
            'created_at' => $this->created_at?->toISOString(),
            'cv_document' => $this->whenLoaded('cvDocument', fn () => [
                'id' => $this->cvDocument->id,
                'title' => $this->cvDocument->title,
                'original_filename' => $this->cvDocument->original_filename,
            ]),
            'job_posting' => $this->whenLoaded('jobPosting', fn () => [
                'id' => $this->jobPosting->id,
                'job_title' => $this->jobPosting->job_title,
                'company_name' => $this->jobPosting->company_name,
                'location' => $this->jobPosting->location,
            ]),
            'job_requirement' => $this->whenLoaded('jobRequirement', fn () => [
                'role_category' => $this->jobRequirement->role_category,
                'required_skills' => $this->jobRequirement->required_skills ?? [],
                'preferred_skills' => $this->jobRequirement->preferred_skills ?? [],
                'technical_qualifications' => $this->jobRequirement->technical_qualifications ?? [],
                'educational_requirements' => $this->jobRequirement->educational_requirements ?? [],
                'work_experience_requirements' => $this->jobRequirement->work_experience_requirements ?? [],
                'responsibilities' => $this->jobRequirement->responsibilities ?? [],
            ]),
            'matching_results' => $this->whenLoaded('matchingResults', fn () => $this->matchingResults->map(fn ($m) => [
                'id' => $m->id,
                'category' => $m->category,
                'requirement_name' => $m->requirement_name,
                'match_status' => $m->match_status,
                'cv_evidence' => $m->cv_evidence,
                'cv_section' => $m->cv_section,
                'explanation' => $m->explanation,
                'recommendation' => $m->recommendation,
            ])->values()),
            'recommendations' => $this->whenLoaded('recommendations', fn () => $this->recommendations->map(fn ($r) => [
                'id' => $r->id,
                'category' => $r->category,
                'priority' => $r->priority,
                'title' => $r->title,
                'reason' => $r->reason,
                'evidence_reference' => $r->evidence_reference,
                'suggested_action' => $r->suggested_action,
                'needs_user_confirmation' => $r->needs_user_confirmation,
                'confirmation_question' => $r->confirmation_question,
                'suggested_answers' => $r->suggested_answers ?? [],
            ])->values()),
            'optimized_cvs' => $this->whenLoaded('optimizedCvs', fn () => $this->optimizedCvs->map(fn ($o) => [
                'id' => $o->id,
                'title' => $o->title,
                'created_at' => $o->created_at?->toISOString(),
            ])->values()),
        ];
    }
}
