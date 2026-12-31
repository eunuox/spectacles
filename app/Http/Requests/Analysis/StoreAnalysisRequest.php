<?php

namespace App\Http\Requests\Analysis;

use Illuminate\Foundation\Http\FormRequest;

final class StoreAnalysisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'source_request' => [
                'required',
                'string',
                'min:20',
                'max:20000',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'source_request.required' => 'Please provide a project request.',
            'source_request.min' => 'The project request must contain at least 20 characters.',
            'source_request.max' => 'The project request cannot exceed 20,000 characters.',
        ];
    }
}