<?php

namespace App\Http\Requests\JobPosting;

use Illuminate\Foundation\Http\FormRequest;

class StoreJobPostingRequest extends FormRequest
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
            'input_method' => ['sometimes', 'in:url,manual'],
            'source_url' => ['nullable', 'string', 'url:http,https', 'max:1000'],
            'job_title' => ['required', 'string', 'min:2', 'max:200'],
            'company_name' => ['nullable', 'string', 'max:180'],
            'location' => ['nullable', 'string', 'max:180'],
            'employment_type' => ['nullable', 'string', 'max:80'],
            'job_description' => ['required', 'string', 'min:20', 'max:25000'],
            'job_responsibilities' => ['nullable', 'string', 'max:15000'],
            'required_skills' => ['nullable', 'array', 'max:80'],
            'required_skills.*' => ['string', 'max:80'],
            'preferred_skills' => ['nullable', 'array', 'max:80'],
            'preferred_skills.*' => ['string', 'max:80'],
            'qualifications' => ['nullable', 'string', 'max:15000'],
            'work_experience_requirements' => ['nullable', 'string', 'max:255'],
            'education_requirements' => ['nullable', 'string', 'max:255'],
            'extraction_status' => ['sometimes', 'in:extracted,partial,manual'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'job_title.required' => 'Judul posisi pekerjaan wajib diisi.',
            'job_description.required' => 'Deskripsi pekerjaan wajib diisi.',
            'job_description.min' => 'Deskripsi pekerjaan minimal 20 karakter agar informatif.',
        ];
    }
}
