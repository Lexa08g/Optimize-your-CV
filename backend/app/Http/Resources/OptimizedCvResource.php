<?php

namespace App\Http\Resources;

use App\Models\OptimizedCv;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin OptimizedCv
 */
class OptimizedCvResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'cv_document_id' => $this->cv_document_id,
            'cv_analysis_id' => $this->cv_analysis_id,
            'job_posting_id' => $this->job_posting_id,
            'title' => $this->title,
            'template_name' => $this->template_name ?: 'editorial_serif',
            'section_order' => $this->section_order ?? OptimizedCv::DEFAULT_SECTION_ORDER,
            'hidden_sections' => $this->hidden_sections ?? [],
            'original_snapshot' => $this->original_snapshot,
            'optimized_content' => $this->optimized_content,
            'change_highlights' => $this->change_highlights ?? [],
            'selected_recommendations' => $this->selected_recommendations ?? [],
            'clarification_questions' => $this->clarification_questions ?? [],
            'model_used' => $this->model_used,
            'cv_document' => $this->whenLoaded('cvDocument', fn () => [
                'id' => $this->cvDocument->id,
                'title' => $this->cvDocument->title,
            ]),
            'job_posting' => $this->whenLoaded('jobPosting', fn () => [
                'id' => $this->jobPosting->id,
                'job_title' => $this->jobPosting->job_title,
                'company_name' => $this->jobPosting->company_name,
            ]),
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
