<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JobRequirement extends Model
{
    use HasFactory;

    protected $fillable = [
        'job_posting_id',
        'role_category',
        'required_skills',
        'preferred_skills',
        'technical_qualifications',
        'educational_requirements',
        'work_experience_requirements',
        'responsibilities',
        'raw_ai_response',
        'model_used',
    ];

    protected function casts(): array
    {
        return [
            'required_skills' => 'array',
            'preferred_skills' => 'array',
            'technical_qualifications' => 'array',
            'educational_requirements' => 'array',
            'work_experience_requirements' => 'array',
            'responsibilities' => 'array',
            'raw_ai_response' => 'array',
        ];
    }

    public function jobPosting(): BelongsTo
    {
        return $this->belongsTo(JobPosting::class);
    }
}
