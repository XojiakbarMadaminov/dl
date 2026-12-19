<?php

namespace App\Modules\Survey\Http\Requests;

use App\Modules\Survey\Enums\SurveyDifficulty;
use Illuminate\Validation\Rule;

trait SurveyCardFields
{
    /** @return array<string, mixed> */
    private function cardRules(): array
    {
        return [
            'difficulty' => ['nullable', 'string', Rule::in(SurveyDifficulty::cases())],
            'duration_minutes' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'participant_limit' => ['nullable', 'integer', 'min:1', 'max:2147483647'],
            'reward_uzs' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /** @return array<string, array{description: string, example: mixed}> */
    private function cardParameters(): array
    {
        return [
            'difficulty' => ['description' => 'Survey difficulty for respondents.', 'example' => 'easy'],
            'duration_minutes' => ['description' => 'Estimated completion time in minutes.', 'example' => 10],
            'participant_limit' => ['description' => 'Maximum number of non-test participants. Null means unlimited.', 'example' => 100],
            'reward_uzs' => ['description' => 'Advertised amount in whole UZS for display only. No payout is issued.', 'example' => 45000],
        ];
    }
}
