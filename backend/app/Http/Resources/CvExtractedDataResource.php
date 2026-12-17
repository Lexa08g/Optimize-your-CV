<?php

namespace App\Http\Resources;

use App\Models\CvExtractedData;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin CvExtractedData
 */
class CvExtractedDataResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'personal_info' => array_merge([
                'full_name' => '',
                'headline' => '',
                'email' => '',
                'phone' => '',
                'location' => '',
                'linkedin_url' => '',
                'github_url' => '',
                'portfolio_url' => '',
            ], is_array($this->personal_info) ? $this->personal_info : []),
            'professional_summary' => $this->professional_summary ?? '',
            'skill_groups' => $this->skill_groups ?? [],
            'education' => $this->education ?? [],
            'work_experience' => $this->work_experience ?? [],
            'internship_experience' => $this->internship_experience ?? [],
            'projects' => $this->projects ?? [],
            'organizations' => $this->organizations ?? [],
            'technical_skills' => $this->technical_skills ?? [],
            'soft_skills' => $this->soft_skills ?? [],
            'certifications' => $this->certifications ?? [],
            'currently_learning' => $this->currently_learning ?? [],
            'updated_at' => $this->updated_at?->toISOString(),
        ];
    }
}
