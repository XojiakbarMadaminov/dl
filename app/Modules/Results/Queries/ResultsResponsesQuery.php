<?php

namespace App\Modules\Results\Queries;

use App\Exceptions\ApiException;
use App\Modules\Organization\Models\Organization;
use App\Modules\Participation\Models\Participation;
use App\Modules\Survey\Models\Survey;
use Illuminate\Pagination\LengthAwarePaginator;

class ResultsResponsesQuery
{
    public function __construct(private SurveyParticipationsQuery $participations) {}

    /** @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, Participation>
     */
    public function list(Survey|Organization $scope, array $filters): LengthAwarePaginator
    {
        return $this->participations->responses($this->participations->build($scope, $filters), $filters)
            ->with(['survey', 'region', 'localArea'])->paginate($filters['per_page'] ?? 25)->withQueryString();
    }

    public function detail(Organization $organization, Participation $participation, ?Survey $survey): Participation
    {
        if ($participation->survey->organization_id !== $organization->id || ($survey && $participation->survey_id !== $survey->id) || $participation->is_test) {
            throw new ApiException('Response not found in this scope.', 'NOT_FOUND', 404);
        }

        return $participation->load(['survey.pages.questions', 'answers.options', 'questionStates', 'region', 'localArea']);
    }
}
