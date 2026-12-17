<?php

namespace App\Http\Resources;

use App\Models\JobPosting;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin JobPosting
 */
class JobPostingResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'input_method' => $this->input_method,
            'source_url' => $this->source_url,
            'source_domain' => $this->source_domain,
            'job_title' => $this->job_title,
            'company_name' => $this->company_name,
            'location' => $this->location,
            'employment_type' => $this->employment_type,
            'job_description' => $this->job_description,
            'job_responsibilities' => $this->job_responsibilities,
            'required_skills' => $this->required_skills ?? [],
            'preferred_skills' => $this->preferred_skills ?? [],
            'qualifications' => $this->qualifications,
            'work_experience_requirements' => $this->work_experience_requirements,
            'education_requirements' => $this->education_requirements,
            'extraction_status' => $this->extraction_status,
            'created_at' => $this->created_at?->toISOString(),
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
