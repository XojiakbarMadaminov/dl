<?php

namespace App\Modules\Survey\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class BackPreviewRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'locale' => ['sometimes', 'string'],
            'previous_answers' => ['sometimes', 'array', 'max:1000'],
        ];
    }

    public function bodyParameters(): array
    {
        return [
            'locale' => ['description' => 'Survey locale; defaults to the survey default.', 'example' => 'uz'],
            'previous_answers' => ['description' => 'Earlier applicable page answers; omit unfinished current-page answers.', 'example' => ['101' => 502]],
        ];
    }
}
