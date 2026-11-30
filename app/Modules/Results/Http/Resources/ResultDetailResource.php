<?php

namespace App\Modules\Results\Http\Resources;

use App\Modules\Participation\Models\Participation;
use Illuminate\Http\Request;

class ResultDetailResource extends ResultResponseResource
{
    public function toArray(Request $request): array
    {
        /** @var Participation $participation */
        $participation = $this->resource;
        $locale = $participation->locale;
        $fallback = $participation->survey->default_locale;
        $answers = $participation->answers->keyBy('question_id');
        $states = $participation->questionStates->keyBy('question_id');
        $rows = [];
        foreach ($participation->survey->pages->sortBy('position') as $page) {
            foreach ($page->questions->sortBy('position') as $question) {
                $answer = $answers->get($question->id);
                $state = $states->get($question->id)->state->value ?? 'unknown';
                if ($state === 'skipped') {
                    $answer = null;
                }
                $rows[] = [
                    'question_id' => $question->id, 'page_id' => $page->id, 'position' => $question->position,
                    'question_title' => $question->title[$locale] ?? $question->title[$fallback] ?? '',
                    'type' => $question->type->value, 'display_state' => $state,
                    'answer_state' => $answer ? 'answered' : ($state === 'shown' ? 'unanswered' : $state),
                    'text_value' => $answer?->text_value, 'number_value' => $answer?->number_value,
                    'selected_options' => $answer?->options->map(fn ($option) => ['id' => $option->id, 'label' => $option->label[$locale] ?? $option->label[$fallback] ?? ''])->all() ?? [],
                ];
            }
        }

        return [...parent::toArray($request), 'answers' => $rows];
    }
}
