<?php

namespace App\Modules\Survey\Actions;

use App\Modules\Participation\Services\SurveyFlow;
use App\Modules\Participation\Validators\AnswerValidator;
use App\Modules\Survey\Models\Survey;
use App\Modules\Survey\Models\SurveyPage;
use App\Modules\Survey\Services\PreviewFlowContext;

class PreviewSurveyStepAction
{
    public function __construct(private SurveyFlow $flow, private AnswerValidator $validator, private PreviewFlowContext $context) {}

    public function execute(Survey $survey, SurveyPage $page, string $locale, array $answers, array $previousAnswers): array
    {
        $path = $this->context->validate($survey, $page, $previousAnswers);
        $this->validator->validatePageAnswers($page, $answers, applicableQuestionIds: $path['question_ids']);
        $currentAnswers = array_intersect_key($answers, array_flip($page->questions->pluck('id')->all()));
        $combined = array_replace($previousAnswers, $currentAnswers);
        $path = $this->flow->path($survey, $combined);

        return ['valid' => true, ...$this->flow->navigation($survey, $page, $locale, $path['answers'])];
    }
}
