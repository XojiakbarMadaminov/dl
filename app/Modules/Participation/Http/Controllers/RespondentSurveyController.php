<?php

namespace App\Modules\Participation\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Participation\Http\Requests\RespondentSurveyRequest;
use App\Modules\Participation\Http\Resources\RespondentSurveyResource;
use App\Modules\Participation\Queries\RespondentSurveysQuery;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

/**
 * @group Respondent
 *
 * Browse active surveys, start or resume participation, save answers and complete surveys.
 */
class RespondentSurveyController extends Controller
{
    /**
     * List Active Surveys
     *
     * Newest publications first. Each item includes only the caller's participation state (not_started, in_progress or completed).
     * Browsing never starts a participation.
     *
     * @authenticated
     *
     * @response 200 {
     *   "data": [
     *     {"id":1,"title":"Отзывы","description":"Оцените сервис","organization_name":"Example Market","survey_type":"multiple_choice","difficulty":"easy","duration_minutes":10,"reward_uzs":45000,"remaining_slots":87,"can_start":true,"welcome_message":"Добро пожаловать","locales":["uz","ru"],"default_locale":"uz","locale":"ru","published_at":"2026-10-19T10:00:00+00:00","participation_id":null,"participation_status":"not_started"}
     *   ],
     *   "links":{"first":"?page=1","last":"?page=1","prev":null,"next":null},
     *   "meta":{"current_page":1,"from":1,"last_page":1,"per_page":20,"to":1,"total":1}
     * }
     */
    public function index(RespondentSurveyRequest $request, RespondentSurveysQuery $query): AnonymousResourceCollection
    {
        $surveys = $query->forUser($request->user(), $request->validated())
            ->paginate($request->integer('per_page', 20))
            ->appends($request->safe()->except('page'));

        return RespondentSurveyResource::collection($surveys);
    }

    /**
     * Get Active Survey
     *
     * Read localized survey information and the caller's participation state without starting or resuming a session.
     *
     * @authenticated
     *
     * @urlParam survey integer required Active survey ID. Example: 1
     *
     * @response 200 {"data":{"id":1,"title":"Отзывы","description":"Оцените сервис","organization_name":"Example Market","survey_type":"multiple_choice","difficulty":"easy","duration_minutes":10,"reward_uzs":45000,"remaining_slots":86,"can_start":false,"welcome_message":"Добро пожаловать","locales":["uz","ru"],"default_locale":"uz","locale":"ru","published_at":"2026-10-19T10:00:00+00:00","participation_id":14,"participation_status":"in_progress"}}
     * @response 404 {"error":{"code":"NOT_FOUND","message":"Resource not found.","fields":{}}}
     */
    public function show(RespondentSurveyRequest $request, int $survey, RespondentSurveysQuery $query): RespondentSurveyResource
    {
        return new RespondentSurveyResource($query->forUser($request->user(), $request->validated())->findOrFail($survey));
    }
}
