<?php

namespace App\Modules\Results\Services;

use App\Modules\Participation\Models\Participation;
use App\Modules\Participation\Services\SurveyFlow;
use App\Modules\Results\Enums\QuestionDisplayState;
use App\Modules\Results\Models\ParticipationQuestionState;

class ParticipationAnalytics
{
    public function __construct(private SurveyFlow $flow) {}

    // Called inside the participation write transaction, never by reporting queries.
    public function reconcile(Participation $participation, bool $terminal = false): void
    {
        if (! $participation->analytics_tracking) {
            return;
        }
        $survey = $participation->survey;
        $path = $this->flow->path($survey, $this->flow->answers($participation));
        $current = $survey->pages->firstWhere('id', $participation->current_page_id);
        $frontier = $terminal ? PHP_INT_MAX : ($current->position ?? 0);
        $known = $participation->questionStates()->get()->keyBy('question_id');
        $rows = [];
        foreach ($survey->pages as $page) {
            foreach ($page->questions as $question) {
                $previous = $known->get($question->id);
                $applicable = in_array($question->id, $path['question_ids'], true);
                $state = match (true) {
                    ! $applicable && ($terminal || $page->position <= $frontier || $previous?->shown_at !== null) => QuestionDisplayState::SKIPPED,
                    $applicable && $previous?->shown_at !== null => QuestionDisplayState::SHOWN,
                    $applicable && $page->position <= $frontier => QuestionDisplayState::UNKNOWN,
                    default => QuestionDisplayState::NOT_REACHED,
                };
                $rows[] = [
                    'participation_id' => $participation->id, 'question_id' => $question->id,
                    'state' => $state->value, 'shown_at' => $previous?->shown_at,
                    'created_at' => $previous->created_at ?? now(), 'updated_at' => now(),
                ];
            }
        }
        if ($rows !== []) {
            ParticipationQuestionState::upsert($rows, ['participation_id', 'question_id'], ['state', 'shown_at', 'updated_at']);
        }
    }

    public function device(?string $agent): ?string
    {
        if (! $agent) {
            return null;
        }
        if (preg_match('/iPad|Tablet|Android(?!.*Mobile)/i', $agent)) {
            return 'tablet';
        }
        if (preg_match('/Mobile|iPhone/i', $agent)) {
            return 'mobile';
        }

        return preg_match('/Windows NT|Macintosh|X11/i', $agent) ? 'desktop' : null;
    }
}
