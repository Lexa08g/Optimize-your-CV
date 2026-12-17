<?php

namespace App\Http\Requests\Ai;

use Illuminate\Foundation\Http\FormRequest;

class OptimizeCvRequest extends FormRequest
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
            'selected_recommendations' => ['sometimes', 'array', 'max:30'],
            'selected_recommendations.*.id' => ['required', 'integer'],
            'selected_recommendations.*.user_note' => ['nullable', 'string', 'max:500'],
        ];
    }
}
