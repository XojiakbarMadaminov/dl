<?php

namespace App\Modules\Results\Queries;

use App\Modules\Organization\Models\Organization;
use App\Modules\Results\Models\ResultArea;
use App\Modules\Survey\Models\Survey;
use Illuminate\Database\Eloquent\Builder;

class ResultsGeographyQuery
{
    public function __construct(private SurveyParticipationsQuery $participations) {}

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function execute(Survey|Organization $scope, array $filters): array
    {
        $metric = $filters['metric'] ?? 'completed_count';
        $reason = match (true) {
            $metric === 'completion_rate' && count($filters['statuses'] ?? []) === 1 => 'ALL_STATUSES_REQUIRED',
            $metric === 'option_share' && ! empty($filters['option_ids']) && (int) ($filters['question_id'] ?? 0) === (int) ($filters['metric_question_id'] ?? 0) => 'REMOVE_SAME_QUESTION_FILTER',
            default => null,
        };
        $parent = isset($filters['parent_id']) ? ResultArea::find($filters['parent_id']) : null;
        $areas = ResultArea::query()->when($parent, fn ($q) => $q->where('parent_id', $parent->id), fn ($q) => $q->whereNull('parent_id'))->get();
        $column = $parent ? 'local_area_id' : 'region_id';
        $base = $this->participations->build($scope, $filters);
        if ($parent) {
            $base->where($parent->level === 'region' ? 'region_id' : 'local_area_id', $parent->id);
        }
        $totals = $this->groupCounts(clone $base, $column);
        $denominators = [];
        $numerators = [];
        if ($metric === 'option_share') {
            $answered = (clone $base)->whereHas('answers', fn (Builder $q) => $q->where('question_id', $filters['metric_question_id']));
            $selected = (clone $answered)->whereHas('answers', fn (Builder $q) => $q->where('question_id', $filters['metric_question_id'])
                ->whereHas('options', fn (Builder $q) => $q->where('survey_question_options.id', $filters['metric_option_id'])));
            $denominators = $this->groupCounts($answered, $column);
            $numerators = $this->groupCounts($selected, $column);
        }
        $data = [];
        foreach ($areas as $area) {
            $row = $this->row($totals[$area->id] ?? null, $metric, $reason, $denominators[$area->id]['started'] ?? 0, $numerators[$area->id]['started'] ?? 0);
            $data[] = [...$row, 'id' => $area->id, 'parent_id' => $area->parent_id, 'code' => $area->code, 'name' => $area->name, 'geometry_id' => $area->geometry_id, 'source' => $area->source];
        }
        usort($data, fn ($a, $b) => [$b['completed_count'], $a['id']] <=> [$a['completed_count'], $b['id']]);
        $sum = ['started' => array_sum(array_column($totals, 'started')), 'completed' => array_sum(array_column($totals, 'completed'))];

        return [
            'metric' => $metric, 'available' => $reason === null, 'reason' => $reason,
            'unit' => $metric === 'completed_count' ? 'count' : 'percent', 'parent_id' => $parent?->id,
            'areas' => $data,
            'total' => $this->row($sum, $metric, $reason, array_sum(array_column($denominators, 'started')), array_sum(array_column($numerators, 'started'))),
            'unknown' => $this->row($totals['unknown'] ?? null, $metric, $reason, $denominators['unknown']['started'] ?? 0, $numerators['unknown']['started'] ?? 0),
            'points' => [], 'points_reason' => 'PUBLIC_PLACE_DATA_NOT_RECORDED',
            'catalogue_available' => $areas->isNotEmpty(),
        ];
    }

    /** @return array<string|int, array{started: int, completed: int}> */
    private function groupCounts(Builder $query, string $column): array
    {
        return $query->select($column)->selectRaw("COUNT(*) AS started, COUNT(*) FILTER (WHERE status = 'completed') AS completed")
            ->groupBy($column)->get()->mapWithKeys(fn ($row) => [$row->getAttribute($column) ?? 'unknown' => ['started' => (int) $row->getAttribute('started'), 'completed' => (int) $row->getAttribute('completed')]])->all();
    }

    /** @param array{started: int, completed: int}|null $counts
     * @return array<string, mixed>
     */
    private function row(?array $counts, string $metric, ?string $reason, int $answers, int $selected): array
    {
        $started = $counts['started'] ?? 0;
        $completed = $counts['completed'] ?? 0;
        $denominator = $metric === 'option_share' ? $answers : $started;
        $numerator = $metric === 'option_share' ? $selected : $completed;
        $threshold = config('results.low_sample_threshold');

        return [
            'started_count' => $started, 'completed_count' => $completed,
            'numerator' => $numerator, 'denominator' => $denominator,
            'value' => $reason !== null || $started === 0 || ($metric !== 'completed_count' && $denominator === 0) ? null : ($metric === 'completed_count' ? $completed : $numerator / $denominator * 100),
            'completion_rate' => $reason === 'ALL_STATUSES_REQUIRED' || $started === 0 ? null : $completed / $started * 100,
            'data_state' => $reason ?? ($started === 0 || ($metric === 'option_share' && $answers === 0) ? 'NO_DATA' : 'AVAILABLE'),
            'low_sample' => $threshold !== null && $denominator > 0 && $denominator < $threshold,
        ];
    }
}
