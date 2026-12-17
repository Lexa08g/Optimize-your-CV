<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OptimizedCv extends Model
{
    use HasFactory;

    public const DEFAULT_SECTION_ORDER = [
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
    ];

    protected $fillable = [
        'workspace_id',
        'cv_document_id',
        'cv_analysis_id',
        'job_posting_id',
        'title',
        'template_name',
        'section_order',
        'hidden_sections',
        'original_snapshot',
        'optimized_content',
        'change_highlights',
        'selected_recommendations',
        'clarification_questions',
        'model_used',
    ];

    protected function casts(): array
    {
        return [
            'section_order' => 'array',
            'hidden_sections' => 'array',
            'original_snapshot' => 'array',
            'optimized_content' => 'array',
            'change_highlights' => 'array',
            'selected_recommendations' => 'array',
            'clarification_questions' => 'array',
        ];
    }

    public function cvDocument(): BelongsTo
    {
        return $this->belongsTo(UserCvDocument::class, 'cv_document_id');
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(CvAnalysis::class, 'cv_analysis_id');
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }
}
