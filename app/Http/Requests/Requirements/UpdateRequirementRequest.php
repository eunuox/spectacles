<?php

namespace App\Http\Requests\Requirements;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateRequirementRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'description' => ['sometimes', 'string', 'min:3', 'max:5000'],
            'status' => ['sometimes', 'in:confirmed,unclear,missing'],
            'rationale' => ['sometimes', 'nullable', 'string', 'max:5000'],
        ];
    }
}