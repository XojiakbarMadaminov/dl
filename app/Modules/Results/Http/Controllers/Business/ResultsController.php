<?php

namespace App\Modules\Results\Http\Controllers\Business;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Modules\Organization\Models\Organization;
use App\Modules\Participation\Models\Participation;
use App\Modules\Results\Http\Requests\SurveyResultsRequest;
use App\Modules\Results\Http\Resources\ResultDetailResource;
use App\Modules\Results\Http\Resources\ResultsPayloadResource;
use App\Modules\Results\Http\Resources\ResultsResponsePageResource;
use App\Modules\Results\Http\Resources\ResultTextAnswerResource;
use App\Modules\Results\Queries\ResultsCatalogueQuery;
use App\Modules\Results\Queries\ResultsExportQuery;
use App\Modules\Results\Queries\ResultsGeographyQuery;
use App\Modules\Results\Queries\ResultsGeometryQuery;
use App\Modules\Results\Queries\ResultsOverviewQuery;
use App\Modules\Results\Queries\ResultsQuestionQuery;
use App\Modules\Results\Queries\ResultsResponsesQuery;
use App\Modules\Survey\Models\Survey;
use App\Modules\Survey\Models\SurveyQuestion;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;

/**
 * @group Business
 *
 * @subgroup Results & Analytics
 *
 * @authenticated
 */
class ResultsController extends Controller
{
    public function __construct(
        private ResultsOverviewQuery $overview,
        private ResultsCatalogueQuery $catalogues,
        private ResultsResponsesQuery $responses,
        private ResultsQuestionQuery $questions,
        private ResultsGeographyQuery $geography,
        private ResultsExportQuery $exports,
    ) {}

    /**
     * Results Overview
     *
     * Filtered KPIs, start-date trend and completed audience composition. Optional upstream data has explicit availability fields.
     *
     * @response 200 {"data":{"survey_id":null,"started_count":120,"completed_count":96,"in_progress_count":24,"completion_rate":80,"completion_rate_reason":null,"average_duration_seconds":266,"trend":{"period":"day","timezone":"Asia/Tashkent","data":[]},"audience":{},"target":{"available":false,"reason":"TARGET_NOT_CONFIGURED"},"quotas":{"available":false,"reason":"QUOTAS_NOT_CONFIGURED"},"drop_off":{"available":false,"reason":"ABANDONMENT_NOT_RECORDED","data":[]}}}
     */
    public function summary(SurveyResultsRequest $request, Organization $organization): JsonResponse
    {
        return $this->payload($request, $this->overview->execute($request->selectedSurvey() ?? $organization, $request->filters()));
    }

    /**
     * Results Filter Catalogue
     *
     * @response 200 {"data":{"surveys":[],"areas":[],"questions":[],"languages":["uz","ru","en"],"categories":{},"unknown_value":"unknown","availability":{"areas":false,"employment":false,"income_band":false,"nps":false,"matrix":false},"capabilities":{"viewResults":true,"viewResponses":true,"exportResponses":true,"exportResults":true}}}
     */
    public function catalogue(SurveyResultsRequest $request, Organization $organization): JsonResponse
    {
        $data = $this->catalogues->execute($organization, $request->selectedSurvey(), $request->filters());
        $data['capabilities'] = [];
        foreach (['viewResults', 'viewResponses', 'exportResponses', 'exportResults'] as $ability) {
            $data['capabilities'][$ability] = Gate::allows($ability, $organization);
        }

        return $this->payload($request, $data);
    }

    /**
     * Filtered Responses
     *
     * @response 200 {"data":[],"links":{"first":null,"last":null,"prev":null,"next":null},"meta":{"current_page":1,"from":null,"last_page":1,"path":"http://localhost:8000/api/v1/business/organizations/1/results/responses","per_page":25,"to":null,"total":0}}
     */
    public function participations(SurveyResultsRequest $request, Organization $organization): JsonResponse
    {
        $this->authorize('viewResponses', $organization);
        $page = $this->responses->list($request->selectedSurvey() ?? $organization, $request->filters());

        return (new ResultsResponsePageResource($page))->response($request);
    }

    /**
     * Read-only Response Detail
     *
     * All immutable survey questions in page/question order; no account profile fields. Missing display evidence is unknown.
     *
     * @response 200 {"data":{"id":90,"response_id":"JAV-0090","survey_id":1,"survey_title":"Sinov","status":"completed","locale":"uz","started_at":"2026-10-01T10:00:00+00:00","completed_at":"2026-10-01T10:04:26+00:00","duration_seconds":266,"timezone":"Asia/Tashkent","region_id":null,"region":null,"local_area_id":null,"local_area":null,"device_type":null,"channel":null,"answers":[]}}
     */
    public function participationDetail(SurveyResultsRequest $request, Organization $organization, Participation $participation): JsonResponse
    {
        $this->authorize('viewResponses', $organization);
        $response = $this->responses->detail($organization, $participation, $request->selectedSurvey());

        return (new ResultDetailResource($response))->response($request);
    }

    /**
     * Question Analysis and Segment Comparison
     *
     * @response 200 {"data":{"question_id":101,"type":"single_choice","title":"Tanlang","total_responses":120,"denominator":120,"states":{"shown":120,"answered":120,"shown_answered":120,"unanswered":0,"skipped":0,"not_reached":0,"unknown":0},"distribution":[{"option_id":501,"label":"Ha","count":90,"denominator":120,"percentage":75}],"multiple_selections":false}}
     */
    public function questionAggregate(SurveyResultsRequest $request, Organization $organization, SurveyQuestion $question): JsonResponse
    {
        $data = $this->questions->execute($this->survey($request), $question, $request->filters(), Gate::allows('viewResponses', $organization));

        return $this->payload($request, $data);
    }

    /**
     * Searchable Text Answers
     *
     * @response 200 {"data":[{"response_id":"JAV-0090","text":"0"}],"links":{"first":null,"last":null,"prev":null,"next":null},"meta":{"current_page":1,"from":null,"last_page":1,"path":"http://localhost:8000/api/v1/business/organizations/1/results/responses","per_page":25,"to":null,"total":1}}
     */
    public function textAnswers(SurveyResultsRequest $request, Organization $organization, SurveyQuestion $question): JsonResponse
    {
        $this->authorize('viewResponses', $organization);
        $page = $this->questions->text($this->survey($request), $question, $request->filters());

        return ResultTextAnswerResource::collection($page)->response($request);
    }

    /**
     * Geographic Results
     *
     * @response 200 {"data":{"metric":"completed_count","available":true,"reason":null,"unit":"count","parent_id":null,"total":{"started_count":0,"completed_count":0,"numerator":0,"denominator":0,"value":null,"completion_rate":null,"data_state":"NO_DATA","low_sample":false},"unknown":{"started_count":0,"completed_count":0,"numerator":0,"denominator":0,"value":null,"completion_rate":null,"data_state":"NO_DATA","low_sample":false},"points":[],"points_reason":"PUBLIC_PLACE_DATA_NOT_RECORDED","catalogue_available":false,"areas":[]}}
     */
    public function geography(SurveyResultsRequest $request, Organization $organization): JsonResponse
    {
        return $this->payload($request, $this->geography->execute($request->selectedSurvey() ?? $organization, $request->filters()));
    }

    /**
     * Geographic Source Shapes
     *
     * GeoJSON with licensed OCHA source metadata; feature IDs match catalogue codes/geometry_id.
     *
     * @response 200 {"type":"FeatureCollection","source":{"name":"OCHA COD-AB / HDX","license":"CC BY 3.0 IGO"},"features":[]}
     */
    public function geometry(SurveyResultsRequest $request, Organization $organization, ResultsGeometryQuery $query): BinaryFileResponse
    {
        return response()->file($query->path($request->input('geometry_level', 'region')), ['Content-Type' => 'application/geo+json']);
    }

    /**
     * Results Export Preview
     *
     * @response 200 {"data":{"export_type":"responses","format":"csv","survey_id":null,"filters":{},"search_applied":false,"matched_count":0,"available":false,"reason":"NO_MATCHING_RESPONSES","columns":["Response ID"]}}
     */
    public function exportPreview(SurveyResultsRequest $request, Organization $organization): JsonResponse
    {
        $this->authorizeExport($request, $organization);

        return $this->payload($request, $this->exports->preview($organization, $request->selectedSurvey(), $request->filters()));
    }

    /**
     * Download Results CSV
     *
     * UTF-8 CSV attachment for every matching row, with formula neutralization and separate individual/aggregate export permissions.
     *
     * @response 422 {"error":{"code":"NO_MATCHING_RESPONSES","message":"No matching responses to export.","fields":{}}}
     */
    public function export(SurveyResultsRequest $request, Organization $organization): Response
    {
        $this->authorizeExport($request, $organization);

        return response($this->exports->execute($organization, $request->selectedSurvey(), $request->filters()), 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="results_'.now()->format('Ymd_His').'.csv"',
        ]);
    }

    private function authorizeExport(SurveyResultsRequest $request, Organization $organization): void
    {
        $this->authorize($request->input('export_type', 'responses') === 'questions' ? 'exportResults' : 'exportResponses', $organization);
    }

    private function survey(SurveyResultsRequest $request): Survey
    {
        return $request->selectedSurvey() ?? throw new ApiException('Select one survey.', 'SURVEY_REQUIRED', 422);
    }

    /** @param array<string, mixed> $data */
    private function payload(SurveyResultsRequest $request, array $data): JsonResponse
    {
        return (new ResultsPayloadResource($data))->response($request);
    }
}
