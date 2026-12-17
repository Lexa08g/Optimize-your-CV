<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CvAnalysis extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'cv_document_id',
        'job_posting_id',
        'job_requirement_id',
        'status',
        'compatibility_score',
        'score_breakdown',
        'scoring_weights',
        'summary',
        'gap_summary',
        'model_used',
    ];

    protected function casts(): array
    {
        return [
            'compatibility_score' => 'float',
            'score_breakdown' => 'array',
            'scoring_weights' => 'array',
            'gap_summary' => 'array',
        ];
    }

    public function cvDocument(): BelongsTo
    {
        return $this->belongsTo(UserCvDocument::class, 'cv_document_id');
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }

    public function jobRequirement(): BelongsTo
    {
        return $this->belongsTo(JobRequirement::class);
    }

    public function matchingResults(): HasMany
    {
        return $this->hasMany(CvMatchingResult::class)->orderBy('sort_order');
    }

    public function recommendations(): HasMany
    {
        return $this->hasMany(CvRecommendation::class);
    }

    public function optimizedCvs(): HasMany
    {
        return $this->hasMany(OptimizedCv::class);
    }
}
