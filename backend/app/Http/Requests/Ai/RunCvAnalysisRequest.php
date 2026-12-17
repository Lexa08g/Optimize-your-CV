<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

class RunCvAnalysisRequest extends FormRequest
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
            'cv_document_id' => ['required', 'integer', 'exists:user_cv_documents,id'],
            'job_posting_id' => ['required', 'integer', 'exists:job_postings,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'cv_document_id.required' => 'Pilih dokumen CV yang ingin dianalisis.',
            'job_posting_id.required' => 'Pilih lowongan pekerjaan tujuan analisis.',
        ];
    }
}
