<?php

namespace App\Http\Requests\Cv;

use Illuminate\Foundation\Http\FormRequest;

class UpdateCvRequest extends FormRequest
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
            'title' => ['sometimes', 'required', 'string', 'min:2', 'max:160'],
            'is_confirmed' => ['sometimes', 'boolean'],
            'personal_info' => ['sometimes', 'nullable', 'array'],
            'personal_info.full_name' => ['nullable', 'string', 'max:160'],
            'personal_info.headline' => ['nullable', 'string', 'max:200'],
            'personal_info.email' => ['nullable', 'string', 'max:255'],
            'personal_info.phone' => ['nullable', 'string', 'max:40'],
            'personal_info.location' => ['nullable', 'string', 'max:160'],
            'personal_info.linkedin_url' => ['nullable', 'string', 'max:255'],
            'personal_info.github_url' => ['nullable', 'string', 'max:255'],
            'personal_info.portfolio_url' => ['nullable', 'string', 'max:255'],
            'professional_summary' => ['sometimes', 'nullable', 'string', 'max:5000'],
            'skill_groups' => ['sometimes', 'nullable', 'array', 'max:20'],
            'education' => ['sometimes', 'nullable', 'array', 'max:30'],
            'work_experience' => ['sometimes', 'nullable', 'array', 'max:40'],
            'internship_experience' => ['sometimes', 'nullable', 'array', 'max:30'],
            'projects' => ['sometimes', 'nullable', 'array', 'max:40'],
            'organizations' => ['sometimes', 'nullable', 'array', 'max:30'],
            'technical_skills' => ['sometimes', 'nullable', 'array', 'max:100'],
            'technical_skills.*' => ['string', 'max:80'],
            'soft_skills' => ['sometimes', 'nullable', 'array', 'max:100'],
            'soft_skills.*' => ['string', 'max:80'],
            'certifications' => ['sometimes', 'nullable', 'array', 'max:40'],
            'currently_learning' => ['sometimes', 'nullable', 'array', 'max:30'],
            'currently_learning.*' => ['string', 'max:255'],
        ];
    }
}
