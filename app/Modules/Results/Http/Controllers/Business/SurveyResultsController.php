<?php

namespace App\Modules\Results\Http\Controllers\Business;

use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Organization;
use App\Modules\Participation\Models\Participation;
use App\Modules\Results\Http\Requests\SurveyResultsRequest;
use App\Modules\Survey\Models\Survey;
use App\Modules\Survey\Models\SurveyQuestion;
use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * @group Business
 *
 * @subgroup Results & Analytics
 *
 * @authenticated
 */
class SurveyResultsController extends Controller
{
    public function __construct(private ResultsController $results) {}

    public function summary(SurveyResultsRequest $request, Organization $organization, Survey $survey): JsonResponse
    {
        return $this->results->summary($request, $organization);
    }

    public function questionAggregate(SurveyResultsRequest $request, Organization $organization, Survey $survey, SurveyQuestion $question): JsonResponse
    {
        return $this->results->questionAggregate($request, $organization, $question);
    }

    public function participations(SurveyResultsRequest $request, Organization $organization, Survey $survey): JsonResponse
    {
        return $this->results->participations($request, $organization);
    }

    public function participationDetail(SurveyResultsRequest $request, Organization $organization, Survey $survey, Participation $participation): JsonResponse
    {
        return $this->results->participationDetail($request, $organization, $participation);
    }

    public function export(SurveyResultsRequest $request, Organization $organization, Survey $survey): Response
    {
        return $this->results->export($request, $organization);
    }
}
