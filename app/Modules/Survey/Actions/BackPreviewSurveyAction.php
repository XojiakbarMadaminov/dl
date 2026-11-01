<?php

namespace App\Modules\Survey\Actions;

use App\Modules\Participation\Services\SurveyFlow;
use App\Modules\Survey\Models\Survey;
use App\Modules\Survey\Models\SurveyPage;
use App\Modules\Survey\Services\PreviewFlowContext;

class BackPreviewSurveyAction
{
    public function __construct(private SurveyFlow $flow, private PreviewFlowContext $context) {}

    public function execute(Survey $survey, SurveyPage $page, string $locale, array $previousAnswers): array
    {
        $path = $this->context->validate($survey, $page, $previousAnswers);
        $index = (int) array_search($page->id, $path['page_ids'], true);
        $previousPageId = $path['page_ids'][max(0, $index - 1)];
        $previousPage = $survey->pages->firstWhere('id', $previousPageId);
        $questionIds = $previousPage->questions->pluck('id')->all();
        $earlierPageIds = array_slice($path['page_ids'], 0, max(0, $index - 1));
        $earlierQuestionIds = $survey->pages->whereIn('id', $earlierPageIds)->flatMap(fn ($page) => $page->questions->pluck('id'))->all();

        return [
            ...$this->flow->navigation($survey, $previousPage, $locale, $path['answers']),
            'answers' => array_intersect_key($path['answers'], array_flip($questionIds)),
            'previous_answers' => array_intersect_key($path['answers'], array_flip($earlierQuestionIds)),
        ];
    }
}
