<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CvRecommendation extends Model
{
    use HasFactory;

    protected $fillable = [
        'cv_analysis_id',
        'category',
        'priority',
        'title',
        'reason',
        'evidence_reference',
        'suggested_action',
        'needs_user_confirmation',
        'confirmation_question',
        'suggested_answers',
    ];

    protected function casts(): array
    {
        return [
            'needs_user_confirmation' => 'boolean',
            'suggested_answers' => 'array',
        ];
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(CvAnalysis::class, 'cv_analysis_id');
    }
}
