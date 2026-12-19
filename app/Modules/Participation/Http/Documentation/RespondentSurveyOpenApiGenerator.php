<?php

namespace App\Modules\Participation\Http\Documentation;

use App\Modules\Participation\Enums\ParticipationStatus;
use App\Modules\Survey\Enums\QuestionType;
use App\Modules\Survey\Enums\SurveyDifficulty;
use Knuckles\Camel\Output\OutputEndpointData;
use Knuckles\Scribe\Writing\OpenApiSpecGenerators\OpenApiGenerator;

class RespondentSurveyOpenApiGenerator extends OpenApiGenerator
{
    public function pathItem(array $pathItem, array $groupedEndpoints, OutputEndpointData $endpoint): array
    {
        if ($endpoint->httpMethods[0] !== 'GET' || ! in_array($endpoint->uri, ['api/v1/respondent/surveys', 'api/v1/respondent/surveys/{survey}'], true)) {
            return $pathItem;
        }

        $data = &$pathItem['responses'][200]['content']['application/json']['schema']['properties']['data'];
        if ($data['type'] === 'array') {
            $fields = &$data['items']['properties'];
        } else {
            $fields = &$data['properties'];
        }

        $fields['participation_id']['type'] = 'integer';
        $fields['participation_status']['enum'] = ['not_started', ...array_column(ParticipationStatus::cases(), 'value')];
        $fields['survey_type']['enum'] = [...QuestionType::values(), 'mixed', null];
        $fields['difficulty']['enum'] = [...array_column(SurveyDifficulty::cases(), 'value'), null];
        foreach (['description', 'welcome_message', 'published_at', 'participation_id', 'survey_type', 'difficulty', 'duration_minutes', 'reward_uzs', 'remaining_slots'] as $key) {
            $fields[$key]['nullable'] = true;
        }

        return $pathItem;
    }
}
