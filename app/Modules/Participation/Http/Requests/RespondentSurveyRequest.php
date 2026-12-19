<?php

namespace App\Modules\Participation\Http\Requests;

use App\Modules\Identity\Enums\PlatformLocale;
use App\Modules\Participation\Enums\ParticipationStatus;
use App\Modules\Survey\Enums\SurveyDifficulty;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RespondentSurveyRequest extends FormRequest
{
    /** @return array<string, mixed> */
    public function rules(): array
    {
        $rules = ['lang' => ['sometimes', 'string', Rule::in(PlatformLocale::values())]];

        if ($this->route()->getActionMethod() === 'index') {
            $rules['search'] = ['nullable', 'string', 'max:100'];
            $rules['difficulty'] = ['sometimes', 'string', Rule::in(SurveyDifficulty::cases())];
            $rules['duration'] = ['sometimes', 'string', Rule::in(['under_5', '5_to_15', 'over_15'])];
            $rules['min_reward'] = ['sometimes', 'integer', 'min:0'];
            $rules['participation_status'] = [
                'sometimes', 'string', Rule::in(['not_started', ...array_column(ParticipationStatus::cases(), 'value')]),
            ];
            $rules['page'] = ['sometimes', 'integer', 'min:1'];
            $rules['per_page'] = ['sometimes', 'integer', 'between:1,100'];
        }

        return $rules;
    }

    /** @return array<string, array<string, mixed>> */
    public function queryParameters(): array
    {
        return [
            'lang' => [
                'description' => 'Preferred language. Existing participations keep their locale. Unavailable languages fall back to the survey default.',
                'example' => 'ru',
            ],
            'search' => [
                'description' => 'Find a literal part of the displayed survey title, ignoring case.',
                'example' => 'Отзыв',
            ],
            'difficulty' => ['description' => 'Filter by difficulty.', 'example' => 'easy'],
            'duration' => ['description' => 'Estimated minutes. The middle range includes both 5 and 15.', 'example' => '5_to_15'],
            'min_reward' => ['description' => 'Minimum advertised amount in whole UZS (inclusive). Zero disables the filter.', 'example' => 30000],
            'participation_status' => [
                'description' => 'Filter by your participation status. Omit to see all active surveys.',
                'example' => 'not_started',
            ],
            'page' => ['description' => 'Page number.', 'example' => 1],
            'per_page' => ['description' => 'Items per page. Defaults to 20.', 'example' => 20],
        ];
    }
}
