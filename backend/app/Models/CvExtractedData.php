<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CvExtractedData extends Model
{
    use HasFactory;

    protected $table = 'cv_extracted_data';

    protected $fillable = [
        'cv_document_id',
        'personal_info',
        'professional_summary',
        'skill_groups',
        'education',
        'work_experience',
        'internship_experience',
        'projects',
        'organizations',
        'technical_skills',
        'soft_skills',
        'certifications',
        'currently_learning',
    ];

    protected function casts(): array
    {
        return [
            'personal_info' => 'array',
            'skill_groups' => 'array',
            'education' => 'array',
            'work_experience' => 'array',
            'internship_experience' => 'array',
            'projects' => 'array',
            'organizations' => 'array',
            'technical_skills' => 'array',
            'soft_skills' => 'array',
            'certifications' => 'array',
            'currently_learning' => 'array',
        ];
    }

    public function cvDocument(): BelongsTo
    {
        return $this->belongsTo(UserCvDocument::class, 'cv_document_id');
    }
}
