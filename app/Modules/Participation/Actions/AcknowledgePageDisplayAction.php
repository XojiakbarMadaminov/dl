<?php

namespace App\Modules\Participation\Actions;

use App\Exceptions\ApiException;
use App\Modules\Participation\Models\Participation;
use App\Modules\Participation\Services\SurveyFlow;
use App\Modules\Results\Enums\QuestionDisplayState;
use App\Modules\Results\Models\ParticipationQuestionState;
use Illuminate\Support\Facades\DB;

class AcknowledgePageDisplayAction
{
    public function __construct(private SurveyFlow $flow) {}

    /** @param list<int> $questionIds */
    public function execute(Participation $participation, int $pageId, array $questionIds): void
    {
        DB::transaction(function () use ($participation, $pageId, $questionIds): void {
            $participation = Participation::query()->lockForUpdate()->findOrFail($participation->id);
            $participation->assertCanAcceptAnswers();
            if ($participation->current_page_id !== $pageId) {
                throw new ApiException('Only the current page can be acknowledged.', 'INVALID_PAGE_FLOW', 422);
            }
            $step = $this->flow->getStep($participation->survey, $participation->currentPage, $participation->locale, $this->flow->answers($participation));
            if (array_diff($questionIds, array_column($step['page']['questions'], 'id')) !== []) {
                throw new ApiException('Only visible current-page questions may be acknowledged.', 'INVALID_PAGE_FLOW', 422);
            }
            foreach ($questionIds as $questionId) {
                $state = ParticipationQuestionState::firstOrNew(['participation_id' => $participation->id, 'question_id' => $questionId]);
                $state->state = QuestionDisplayState::SHOWN;
                $state->shown_at ??= now();
                $state->save();
            }
        });
    }
}
