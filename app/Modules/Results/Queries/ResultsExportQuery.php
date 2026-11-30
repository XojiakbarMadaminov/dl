<?php

namespace App\Modules\Results\Queries;

use App\Exceptions\ApiException;
use App\Modules\Organization\Models\Organization;
use App\Modules\Results\Http\Resources\ResultResponseResource;
use App\Modules\Survey\Models\Survey;
use App\Modules\Survey\Models\SurveyQuestion;
use Illuminate\Http\Request;

class ResultsExportQuery
{
    public function __construct(private SurveyParticipationsQuery $participations, private ResultsQuestionQuery $questions) {}

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function preview(Organization $organization, ?Survey $survey, array $filters): array
    {
        $query = $this->participations->build($survey ?? $organization, $filters);
        $localSearch = ($filters['include_search'] ?? false) && ($filters['export_type'] ?? 'responses') === 'responses';
        if ($localSearch) {
            $query = $this->participations->responses($query, $filters)->reorder();
        }
        $count = $query->count();

        return [
            'export_type' => $filters['export_type'] ?? 'responses', 'format' => 'csv',
            'survey_id' => $survey?->id, 'filters' => $filters, 'search_applied' => (bool) $localSearch,
            'matched_count' => $count, 'available' => $count > 0, 'reason' => $count === 0 ? 'NO_MATCHING_RESPONSES' : null,
            'columns' => ($filters['export_type'] ?? 'responses') === 'questions'
                ? ['Question ID', 'Question', 'Type', 'Segment', 'Value', 'Count', 'Percentage', 'Denominator', 'Reason']
                : [...$this->responseColumns(), ...array_values($this->questionColumns($organization, $survey, $filters))],
        ];
    }

    /** @param array<string, mixed> $filters */
    public function execute(Organization $organization, ?Survey $survey, array $filters): string
    {
        $preview = $this->preview($organization, $survey, $filters);
        if (! $preview['available']) {
            throw new ApiException('No matching responses to export.', 'NO_MATCHING_RESPONSES', 422);
        }
        $stream = fopen('php://temp', 'w+');
        if ($stream === false) {
            throw new ApiException('Unable to create export.', 'EXPORT_FAILED', 500);
        }
        try {
            fwrite($stream, "\xEF\xBB\xBF");
            $this->write($stream, $preview['columns']);
            if ($preview['export_type'] === 'questions') {
                if (! $survey) {
                    throw new ApiException('Select one survey.', 'SURVEY_REQUIRED', 422);
                }
                foreach ($survey->pages()->orderBy('position')->with('questions.options')->get() as $page) {
                    foreach ($page->questions->sortBy('position') as $question) {
                        $result = $this->questions->execute($survey, $question, $filters);
                        $segments = $result['comparison']['segments'] ?? [['value' => '', 'result' => $result]];
                        foreach ($segments as $segment) {
                            $aggregate = $segment['result'];
                            if ($aggregate === null) {
                                $this->write($stream, [$question->id, $result['title'], $result['type'], $segment['value'], '', 0, null, 0, $segment['reason']]);

                                continue;
                            }
                            foreach ($aggregate['distribution'] ?? [['label' => 'Answer count', 'count' => $aggregate['total_responses'], 'percentage' => null]] as $row) {
                                $this->write($stream, [$question->id, $aggregate['title'], $aggregate['type'], $segment['value'], $row['label'] ?? $row['rating'] ?? '', $row['count'], $row['percentage'], $aggregate['total_responses'], $aggregate['total_responses'] === 0 ? 'NO_DATA' : null]);
                            }
                        }
                    }
                }
            } else {
                $columns = $this->questionColumns($organization, $survey, $filters);
                $query = $this->participations->build($survey ?? $organization, $filters);
                if ($preview['search_applied']) {
                    $query = $this->participations->responses($query, $filters)->reorder();
                }
                $request = new Request(isset($filters['locale']) ? ['locale' => $filters['locale']] : []);
                foreach ($query->with(['survey', 'answers.options', 'questionStates', 'region', 'localArea'])->lazyById(100) as $participation) {
                    $row = (new ResultResponseResource($participation))->resolve($request);
                    $cells = [$row['response_id'], $row['survey_id'], $row['survey_title'], $row['status'], $row['locale'], $row['started_at'], $row['completed_at'], $row['duration_seconds'], $row['region'], $row['local_area'], $row['device_type'], $row['channel']];
                    $answers = $participation->answers->keyBy('question_id');
                    $states = $participation->questionStates->keyBy('question_id');
                    $locale = $filters['locale'] ?? $participation->survey->default_locale;
                    foreach ($columns as $questionId => $label) {
                        $answer = $answers->get($questionId);
                        $skipped = ($states->get($questionId)->state->value ?? null) === 'skipped';
                        $cells[] = $answer === null || $skipped ? '' : ($answer->text_value ?? $answer->number_value ?? $answer->options->map(fn ($option) => $option->label[$locale] ?? $option->label[$participation->survey->default_locale] ?? '')->implode(', '));
                    }
                    $this->write($stream, $cells);
                }
            }
            rewind($stream);

            return stream_get_contents($stream) ?: '';
        } finally {
            fclose($stream);
        }
    }

    /** @return list<string> */
    private function responseColumns(): array
    {
        return ['Response ID', 'Survey ID', 'Survey', 'Status', 'Locale', 'Started At', 'Completed At', 'Duration (seconds)', 'Region', 'Local area', 'Device', 'Channel'];
    }

    /** @param array<string, mixed> $filters
     * @return array<int, string>
     */
    private function questionColumns(Organization $organization, ?Survey $survey, array $filters): array
    {
        $surveyIds = Survey::where('organization_id', $organization->id)->when($survey, fn ($q) => $q->whereKey($survey->id))->select('id');

        return SurveyQuestion::whereHas('page', fn ($q) => $q->whereIn('survey_id', $surveyIds))->with('page.survey')->get()
            ->sortBy(fn ($question) => [$question->page->survey_id, $question->page->position, $question->position, $question->id])
            ->mapWithKeys(fn ($question) => [$question->id => 'Q'.$question->id.': '.($question->title[$filters['locale'] ?? $question->page->survey->default_locale] ?? $question->title[$question->page->survey->default_locale] ?? '')])->all();
    }

    /** @param resource $stream
     * @param  array<int, mixed>  $row
     */
    private function write($stream, array $row): void
    {
        fputcsv($stream, array_map(function ($value): string {
            $cell = (string) $value;

            return preg_match('/^[\s\x{FEFF}]*[=+@-]/u', $cell) === 1 ? "'".$cell : $cell;
        }, $row), escape: '');
    }
}
