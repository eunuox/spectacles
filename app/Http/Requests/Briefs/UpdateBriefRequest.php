<?php

namespace App\Http\Requests\Briefs;

use Illuminate\Foundation\Http\FormRequest;

final class UpdateBriefRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'content' => ['required', 'array'],
        ];
    }
}