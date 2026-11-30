<?php

namespace App\Modules\Results\Queries;

use App\Exceptions\ApiException;
use App\Modules\Participation\Models\Answer;
use App\Modules\Results\Models\ParticipationQuestionState;
use App\Modules\Survey\Enums\QuestionType;
use App\Modules\Survey\Models\Survey;
use App\Modules\Survey\Models\SurveyQuestion;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\DB;

class ResultsQuestionQuery
{
    public function __construct(private SurveyParticipationsQuery $participations) {}

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function execute(Survey $survey, SurveyQuestion $question, array $filters, bool $includeText = false): array
    {
        if ($question->page->survey_id !== $survey->id) {
            throw new ApiException('Question does not belong to survey.', 'NOT_FOUND', 404);
        }
        $ids = $this->participations->build($survey, $filters)->select('id');
        $answers = Answer::whereIn('participation_id', $ids)->where('question_id', $question->id);
        $total = (clone $answers)->count();
        $states = ParticipationQuestionState::whereIn('participation_id', $ids)->where('question_id', $question->id)->select('state')->selectRaw('COUNT(*) AS total')->groupBy('state')->pluck('total', 'state');
        $shownAnswered = (clone $answers)->whereIn('participation_id', ParticipationQuestionState::where('question_id', $question->id)->where('state', 'shown')->select('participation_id'))->count();
        $shown = (int) ($states['shown'] ?? 0);
        $unknown = $this->participations->build($survey, $filters)->count() - (int) $states->sum() + (int) ($states['unknown'] ?? 0);
        $locale = $filters['locale'] ?? $survey->default_locale;
        $data = [
            'question_id' => $question->id, 'type' => $question->type->value,
            'title' => $question->title[$locale] ?? $question->title[$survey->default_locale] ?? '',
            'total_responses' => $total, 'denominator' => $total,
            'states' => ['shown' => $shown, 'answered' => $total, 'shown_answered' => $shownAnswered, 'unanswered' => $shown - $shownAnswered, 'skipped' => (int) ($states['skipped'] ?? 0), 'not_reached' => (int) ($states['not_reached'] ?? 0), 'unknown' => $unknown],
        ];
        if ($question->type->requiresOptions()) {
            $counts = DB::table('answer_options')->join('answers', 'answers.id', '=', 'answer_options.answer_id')
                ->whereIn('answers.participation_id', $ids)->where('answers.question_id', $question->id)
                ->groupBy('option_id')->selectRaw('option_id, COUNT(*) AS total')->pluck('total', 'option_id');
            $data['distribution'] = $question->options->map(fn ($option) => [
                'option_id' => $option->id, 'label' => $option->label[$locale] ?? $option->label[$survey->default_locale] ?? '',
                'count' => (int) ($counts[$option->id] ?? 0), 'denominator' => $total,
                'percentage' => $total ? (int) ($counts[$option->id] ?? 0) / $total * 100 : null,
            ])->all();
            $data['multiple_selections'] = $question->type === QuestionType::MULTIPLE_CHOICE;
        } elseif ($question->type === QuestionType::RATING) {
            $counts = (clone $answers)->select('number_value')->selectRaw('COUNT(*) AS total')->groupBy('number_value')->get()->mapWithKeys(fn ($row) => [(int) $row->number_value => (int) $row->getAttribute('total')]);
            $average = (clone $answers)->avg('number_value');
            $data['average'] = $average === null ? null : (float) $average;
            $data['distribution'] = [];
            for ($value = (int) ($question->settings['min'] ?? 1); $value <= (int) ($question->settings['max'] ?? 5); $value++) {
                $count = $counts[$value] ?? 0;
                $data['distribution'][] = ['rating' => $value, 'count' => $count, 'denominator' => $total, 'percentage' => $total ? $count / $total * 100 : null];
            }
        } else {
            $data['text_access'] = $includeText;
            // The paginated text endpoint is authoritative; no individual values leak through aggregate-only access.
        }
        if (! empty($filters['segment_dimension']) && $question->type !== QuestionType::SHORT_TEXT && $question->type !== QuestionType::LONG_TEXT) {
            $data['comparison'] = $this->compare($survey, $question, $filters);
        }

        return $data;
    }

    /** @param array<string, mixed> $filters
     * @return LengthAwarePaginator<int, Answer>
     */
    public function text(Survey $survey, SurveyQuestion $question, array $filters): LengthAwarePaginator
    {
        if ($question->page->survey_id !== $survey->id || ! in_array($question->type, [QuestionType::SHORT_TEXT, QuestionType::LONG_TEXT], true)) {
            throw new ApiException('Select a text question in this survey.', 'INVALID_QUESTION', 422);
        }

        return Answer::whereIn('participation_id', $this->participations->build($survey, $filters)->select('id'))
            ->where('question_id', $question->id)->whereNotNull('text_value')
            ->when(isset($filters['text_search']) && $filters['text_search'] !== '', fn ($q) => $q->whereRaw('POSITION(LOWER(?) IN LOWER(text_value)) > 0', [$filters['text_search']]))
            ->orderByDesc('id')->paginate($filters['per_page'] ?? 25)->withQueryString();
    }

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function compare(Survey $survey, SurveyQuestion $question, array $filters): array
    {
        $dimension = $filters['segment_dimension'];
        $values = $filters['segment_values'];
        unset($filters['segment_dimension'], $filters['segment_values']);
        $key = $dimension === 'locale' ? 'languages' : $dimension.'s';
        $segments = [];
        foreach ($values as $value) {
            $current = $filters[$key] ?? [];
            $conflict = $current !== [] && ! in_array((string) $value, array_map('strval', $current), true);
            if ($conflict) {
                $segments[] = ['value' => $value, 'reason' => 'EXCLUDED_BY_FILTER', 'result' => null];
            } else {
                $segments[] = ['value' => $value, 'reason' => null, 'result' => $this->execute($survey, $question, [...$filters, $key => [$value]])];
            }
        }
        $differences = [];
        if (($segments[0]['result']['total_responses'] ?? 0) > 0 && ($segments[1]['result']['total_responses'] ?? 0) > 0) {
            foreach ($segments[0]['result']['distribution'] as $i => $row) {
                $differences[] = ['option_id' => $row['option_id'] ?? null, 'rating' => $row['rating'] ?? null, 'percentage_points' => $row['percentage'] - $segments[1]['result']['distribution'][$i]['percentage']];
            }
        }

        return ['dimension' => $dimension, 'segments' => $segments, 'differences' => $differences];
    }
}
