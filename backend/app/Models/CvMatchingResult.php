<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CvMatchingResult extends Model
{
    use HasFactory;

    protected $fillable = [
        'cv_analysis_id',
        'category',
        'requirement_name',
        'match_status',
        'cv_evidence',
        'cv_section',
        'explanation',
        'recommendation',
        'sort_order',
    ];

    protected function casts(): array
    {
        return [
            'sort_order' => 'integer',
        ];
    }

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(CvAnalysis::class, 'cv_analysis_id');
    }
}
