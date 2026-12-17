<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasOne;

class JobPosting extends Model
{
    use HasFactory;

    protected $fillable = [
        'workspace_id',
        'input_method',
        'source_url',
        'source_domain',
        'job_title',
        'company_name',
        'location',
        'employment_type',
        'job_description',
        'job_responsibilities',
        'required_skills',
        'preferred_skills',
        'qualifications',
        'work_experience_requirements',
        'education_requirements',
        'extraction_status',
    ];

    protected function casts(): array
    {
        return [
            'required_skills' => 'array',
            'preferred_skills' => 'array',
        ];
    }

    public function latestRequirement(): HasOne
    {
        return $this->hasOne(JobRequirement::class)->latestOfMany();
    }
}
