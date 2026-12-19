<?php

namespace App\Modules\Participation\Http\Controllers;

use App\Exceptions\ApiException;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Participation\Actions\AcknowledgePageDisplayAction;
use App\Modules\Participation\Actions\BackParticipationAction;
use App\Modules\Participation\Actions\CompleteParticipationAction;
use App\Modules\Participation\Actions\SavePageAnswersAction;
use App\Modules\Participation\Actions\StartOrResumeParticipationAction;
use App\Modules\Participation\Http\Requests\AcknowledgePageDisplayRequest;
use App\Modules\Participation\Http\Requests\BackParticipationRequest;
use App\Modules\Participation\Http\Requests\SavePageAnswersRequest;
use App\Modules\Participation\Http\Requests\StartParticipationRequest;
use App\Modules\Participation\Models\Participation;
use App\Modules\Participation\Services\SurveyFlow;
use App\Modules\Survey\Models\Survey;
use App\Modules\Survey\Models\SurveyPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * @group Respondent
 *
 * Core respondent participation flow: starting or resuming surveys, saving page answers, and completing surveys.
 */
class RespondentParticipationController extends Controller
{
    /**
     * Acknowledge Displayed Questions
     *
     * Record current-page questions actually rendered by the owner. Prefetched API pages do not count as shown. Retries preserve the first timestamp.
     *
     * @authenticated
     *
     * @response 200 {"data":{"recorded":true}}
     */
    public function acknowledgeDisplay(
        AcknowledgePageDisplayRequest $request,
        Participation $participation,
        SurveyPage $page,
        AcknowledgePageDisplayAction $action,
    ): JsonResponse {
        $action->execute($participation, $page->id, $request->validated('question_ids'));

        return response()->json(['data' => ['recorded' => true]]);
    }

    /**
     * Start or Resume Participation
     *
     * A new start reserves one slot. A full survey returns 422 SURVEY_FULL for new respondents. Existing sessions can still resume.
     *
     * Starts participation in an ACTIVE survey or resumes an in-progress session. Guarantees exactly one participation per user per survey (`UNIQUE(survey_id, user_id)`). In-progress responses share current_step, next, next_step and can_complete with preview. Render current_step; read navigation is provisional until page submission.
     *
     * @authenticated
     *
     * @urlParam survey int required The ID of the active survey. Example: 1
     *
     * @bodyParam locale string Preferred survey language (must be one of survey locales: uz, ru, en). Optional; defaults to survey default_locale. Example: uz
     *
     * @response 201 {
     *   "participation_id": 1,
     *   "status": "in_progress",
     *   "next": {"type":"page","id":2},
     *   "next_step": {"page":{"id":2},"next":{"type":"completed"}},
     *   "can_complete": false,
     *   "survey": {
     *     "id": 1,
     *     "title": "Mijozlar qoniqishi so‘rovi",
     *     "welcome_message": "Assalomu alaykum! So‘rovnomaga xush kelibsiz."
     *   },
     *   "current_step": {
     *     "page": {
     *       "id": 1,
     *       "title": "Xizmatlardan foydalanish",
     *       "description": null,
     *       "position": 1,
     *       "questions": [
     *         {
     *           "id": 1,
     *           "type": "single_choice",
     *           "title": "Xizmatimizdan qanchalik tez-tez foydalanasiz?",
     *           "is_required": true,
     *           "position": 1,
     *           "options": [
     *             {"id": 1, "label": "Har kuni", "position": 1},
     *             {"id": 2, "label": "Haftada bir necha marta", "position": 2}
     *           ]
     *         }
     *       ]
     *     },
     *     "progress": {"current_step": 1, "total_steps": 2, "percent": 50, "is_first_page": true, "is_last_page": false},
     *     "next": {
     *       "type": "page",
     *       "id": 2
     *     }
     *   }
     * }
     * @response 422 {
     *   "error": {
     *     "code": "SURVEY_NOT_ACTIVE",
     *     "message": "Survey is not open for responses.",
     *     "fields": {}
     *   }
     * }
     */
    public function participate(
        StartParticipationRequest $request,
        Survey $survey,
        StartOrResumeParticipationAction $action,
        SurveyFlow $flow,
    ): JsonResponse {
        /** @var User $user */
        $user = $request->user();

        $locale = $request->input('locale');
        $participation = $action->execute(
            survey: $survey,
            user: $user,
            requestedLocale: is_string($locale) ? $locale : null,
            userAgent: $request->userAgent(),
        );

        if ($participation->status->isCompleted()) {
            return response()->json([
                'participation_id' => $participation->id,
                'status' => $participation->status->value,
                'locale' => $participation->locale,
                'completed' => true,
                'thank_you_message' => $survey->thank_you_message[$participation->locale] ?? null,
            ]);
        }

        $currentPage = $participation->currentPage ?? $survey->pages()->orderBy('position')->firstOrFail();
        $navigation = $flow->navigation($survey, $currentPage, $participation->locale, $flow->answers($participation));

        return response()->json([
            'participation_id' => $participation->id,
            'status' => $participation->status->value,
            'locale' => $participation->locale,
            'survey' => [
                'id' => $survey->id,
                'title' => $survey->title[$participation->locale] ?? '',
                'welcome_message' => $survey->welcome_message[$participation->locale] ?? null,
            ],
            ...$navigation,
        ], 201);
    }

    /**
     * Get Current Participation Step
     *
     * Load the current survey page and answered state for an in-progress session. Includes the same navigation envelope as preview; render current_step on reads and Back. Read navigation is provisional until page submission.
     *
     * @authenticated
     *
     * @urlParam participation int required The ID of the participation session. Example: 1
     *
     * @response 200 {
     *   "participation_id": 1,
     *   "status": "in_progress",
     *   "next": {"type":"page","id":2},
     *   "next_step": {"page":{"id":2},"next":{"type":"completed"}},
     *   "can_complete": false,
     *   "current_step": {
     *     "page": {
     *       "id": 1,
     *       "title": "Xizmatlardan foydalanish",
     *       "position": 1
     *     },
     *     "progress": {"current_step": 1, "total_steps": 2, "percent": 50, "is_first_page": true, "is_last_page": false},
     *     "next": {
     *       "type": "page",
     *       "id": 2
     *     }
     *   }
     * }
     * @response 200 {
     *   "participation_id": 1,
     *   "status": "completed",
     *   "completed": true
     * }
     */
    public function show(Request $request, Participation $participation, SurveyFlow $flow): JsonResponse
    {
        $this->authorizeOwnership($request, $participation);

        if ($participation->status->isCompleted()) {
            return response()->json([
                'participation_id' => $participation->id,
                'status' => $participation->status->value,
                'completed' => true,
            ]);
        }

        $currentPage = $participation->currentPage;
        if (! $currentPage) {
            throw new ApiException('Current page not found.', 'NOT_FOUND', 404);
        }

        $navigation = $flow->navigation($participation->survey, $currentPage, $participation->locale, $flow->answers($participation));

        return response()->json([
            'participation_id' => $participation->id,
            'status' => $participation->status->value,
            'locale' => $participation->locale,
            ...$navigation,
            'answers' => $participation->answers()->with('options')->get()->mapWithKeys(fn ($answer) => [
                $answer->question_id => [
                    'text_value' => $answer->text_value,
                    'number_value' => $answer->number_value,
                    'option_ids' => $answer->options->pluck('id')->all(),
                ],
            ]),
        ]);
    }

    /**
     * Submit Page Answers
     *
     * Validates and saves answers for the given page. Advances participation to the next page determined by SurveyFlow.
     *
     * Important: The frontend MUST NOT calculate the next page; the backend SurveyFlow response dictates navigation.
     *
     * @authenticated
     *
     * @urlParam participation int required The ID of the participation session. Example: 1
     * @urlParam page int required The ID of the page being submitted. Example: 1
     *
     * @bodyParam answers object required Map of question IDs to values: single choice integer option ID; multiple choice distinct option IDs array; rating integer; text string. Example: {"1": 1}
     *
     * @response 200 {
     *   "next": {"type": "completed"},
     *   "can_complete": true,
     *   "next_step": null,
     *   "current_step": {
     *     "page": {"id": 2, "position": 2, "title": "Baholash", "description": null, "questions": []},
     *     "progress": {"current_step": 2, "total_steps": 2, "percent": 100, "is_first_page": false, "is_last_page": true},
     *     "next": {"type": "completed"}
     *   }
     * }
     * @response 422 {
     *   "error": {
     *     "code": "INVALID_ANSWER",
     *     "message": "One or more answers are invalid.",
     *     "fields": {
     *       "answers.1": ["This question is required."]
     *     }
     *   }
     * }
     */
    public function savePage(
        SavePageAnswersRequest $request,
        Participation $participation,
        SurveyPage $page,
        SavePageAnswersAction $action,
    ): JsonResponse {
        $this->authorizeOwnership($request, $participation);

        $answers = $request->validated('answers');
        $result = $action->execute($participation, $page, $answers);

        return response()->json($result);
    }

    /**
     * Complete Participation
     *
     * Finalizes participation session and marks it COMPLETED. Idempotent: repeated calls on an already completed session return success safely.
     *
     * @authenticated
     *
     * @urlParam participation int required The ID of the participation session. Example: 1
     *
     * @response 200 {
     *   "completed": true,
     *   "thank_you_message": "Fikringiz uchun tashakkur!"
     * }
     */
    public function complete(
        Request $request,
        Participation $participation,
        CompleteParticipationAction $action,
    ): JsonResponse {
        $this->authorizeOwnership($request, $participation);

        $result = $action->execute($participation);

        return response()->json($result);
    }

    protected function authorizeOwnership(Request $request, Participation $participation): void
    {
        $user = $request->user();
        if (! $user || $participation->user_id !== $user->id) {
            throw new ApiException(
                message: 'Unauthorized access to participation.',
                errorCode: 'FORBIDDEN',
                statusCode: 403,
            );
        }
    }

    /**
     * Previous Visited Page
     *
     * Returns to the actually visited previous page, not the previous page by position. On the first page this is a no-op.
     *
     * @authenticated
     */
    public function back(BackParticipationRequest $request, Participation $participation, BackParticipationAction $action, SurveyFlow $flow): JsonResponse
    {
        $this->authorizeOwnership($request, $participation);

        return $this->show($request, $action->execute($participation), $flow);
    }
}
