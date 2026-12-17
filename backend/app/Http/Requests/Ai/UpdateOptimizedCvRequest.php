<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

class UpdateOptimizedCvRequest extends FormRequest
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
            'title' => ['sometimes', 'required', 'string', 'min:2', 'max:180'],
            'template_name' => ['sometimes', 'in:editorial_serif,ats_classic,ats_modern'],
            'section_order' => ['sometimes', 'array'],
            'section_order.*' => ['string', 'max:60'],
            'hidden_sections' => ['sometimes', 'array'],
            'hidden_sections.*' => ['string', 'max:60'],
            'optimized_content' => ['sometimes', 'required', 'array'],
        ];
    }
}
