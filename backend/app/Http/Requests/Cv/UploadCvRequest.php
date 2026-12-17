<?php

namespace App\Http\Requests\Cv;

use Illuminate\Foundation\Http\FormRequest;

class UploadCvRequest extends FormRequest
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
            'title' => ['nullable', 'string', 'max:160'],
            'file' => ['required', 'file', 'mimes:pdf,docx', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'file.required' => 'Pilih file CV untuk diunggah.',
            'file.mimes' => 'Format dokumen CV harus PDF atau DOCX.',
            'file.max' => 'Ukuran file CV maksimal 5 MB.',
        ];
    }
}
