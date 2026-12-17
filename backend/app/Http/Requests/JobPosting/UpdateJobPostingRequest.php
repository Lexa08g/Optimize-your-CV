<?php

namespace App\Http\Requests\JobPosting;

use Illuminate\Foundation\Http\FormRequest;

class UpdateJobPostingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'source_url' => ['nullable', 'string', 'url:http,https', 'max:1000'],
            'job_title' => ['sometimes', 'required', 'string', 'min:2', 'max:200'],
            'company_name' => ['nullable', 'string', 'max:180'],
            'location' => ['nullable', 'string', 'max:180'],
            'employment_type' => ['nullable', 'string', 'max:80'],
            'job_description' => ['sometimes', 'required', 'string', 'min:20', 'max:25000'],
            'job_responsibilities' => ['nullable', 'string', 'max:15000'],
            'required_skills' => ['nullable', 'array', 'max:80'],
            'required_skills.*' => ['string', 'max:80'],
            'preferred_skills' => ['nullable', 'array', 'max:80'],
            'preferred_skills.*' => ['string', 'max:80'],
            'qualifications' => ['nullable', 'string', 'max:15000'],
            'work_experience_requirements' => ['nullable', 'string', 'max:255'],
            'education_requirements' => ['nullable', 'string', 'max:255'],
        ];
    }
}
