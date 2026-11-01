<?php

namespace App\Modules\Survey\Services;

use App\Exceptions\ApiException;
use App\Modules\Participation\Services\SurveyFlow;
use App\Modules\Participation\Validators\AnswerValidator;
use App\Modules\Survey\Models\Survey;
use App\Modules\Survey\Models\SurveyPage;
use App\Modules\Survey\Validators\SurveyLogicValidator;

class PreviewFlowContext
{
    public function __construct(private SurveyFlow $flow, private AnswerValidator $validator, private SurveyLogicValidator $logicValidator) {}

    /** Validate the reached preview page without requiring its unfinished answers. */
    public function validate(Survey $survey, SurveyPage $page, array $previousAnswers): array
    {
        $this->logicValidator->validate($survey, $survey->logicRules()->get()->toArray());
        $path = $this->flow->path($survey, $previousAnswers);
        $index = array_search($page->id, $path['page_ids'], true);
        if ($index === false) {
            throw new ApiException('Page is not on the preview path.', 'INVALID_PAGE_FLOW', 422);
        }

        $earlierPageIds = array_slice($path['page_ids'], 0, $index);
        $earlierQuestionIds = [];
        foreach ($survey->pages as $earlierPage) {
            if (in_array($earlierPage->id, $earlierPageIds, true)) {
                $this->validator->validatePageAnswers($earlierPage, $previousAnswers, applicableQuestionIds: $path['question_ids']);
                $earlierQuestionIds = array_merge($earlierQuestionIds, $earlierPage->questions->pluck('id')->all());
            }
        }
        if (array_diff(array_keys($previousAnswers), $earlierQuestionIds) !== []) {
            throw new ApiException('Previous answers must belong to earlier applicable pages.', 'INVALID_PAGE_FLOW', 422);
        }

        return $path;
    }
}
