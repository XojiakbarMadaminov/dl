<?php

namespace App\Modules\Results\Queries;

use App\Modules\Organization\Models\Organization;
use App\Modules\Participation\Models\Participation;
use App\Modules\Survey\Models\Survey;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;

class SurveyParticipationsQuery
{
    /** @param array<string, mixed> $filters
     * @return Builder<Participation>
     */
    public function build(Survey|Organization $scope, array $filters = []): Builder
    {
        $query = Participation::query()->where('is_test', false);
        if ($scope instanceof Survey) {
            $query->where('survey_id', $scope->id);
        } else {
            $query->whereIn('survey_id', Survey::where('organization_id', $scope->id)->select('id'));
            if (! empty($filters['survey_id'])) {
                $query->where('survey_id', $filters['survey_id']);
            }
        }
        $statuses = $filters['statuses'] ?? (isset($filters['status']) ? [$filters['status']] : []);
        $languages = $filters['languages'] ?? (isset($filters['participation_locale']) ? [$filters['participation_locale']] : []);
        if ($statuses !== []) {
            $query->whereIn('status', $statuses);
        }
        if ($languages !== []) {
            $query->whereIn('locale', $languages);
        }
        if (! empty($filters['started_from'])) {
            $query->where('started_at', '>=', Carbon::parse($filters['started_from'], 'Asia/Tashkent')->startOfDay()->utc())
                ->where('started_at', '<', Carbon::parse($filters['started_to'], 'Asia/Tashkent')->startOfDay()->addDay()->utc());
        }
        foreach (['region_id', 'local_area_id', 'gender', 'age_group', 'employment', 'income_band', 'device_type', 'channel'] as $column) {
            $values = $filters[$column.'s'] ?? [];
            if ($values === []) {
                continue;
            }
            $known = array_values(array_filter($values, fn ($value) => $value !== 'unknown'));
            $query->where(function (Builder $query) use ($known, $values, $column): void {
                $query->whereIn($column, $known);
                if (in_array('unknown', $values, true)) {
                    $query->orWhereNull($column);
                }
            });
        }
        if (! empty($filters['question_id']) && ! empty($filters['option_ids'])) {
            $query->whereHas('answers', fn (Builder $answer) => $answer->where('question_id', $filters['question_id'])
                ->whereHas('options', fn (Builder $option) => $option->whereIn('survey_question_options.id', $filters['option_ids'])));
        }

        return $query;
    }

    /** @param Builder<Participation> $query
     * @param  array<string, mixed>  $filters
     * @return Builder<Participation>
     */
    public function responses(Builder $query, array $filters): Builder
    {
        if (isset($filters['search']) && $filters['search'] !== '') {
            $search = $filters['search'];
            // Reject nonnumeric labels as a non-match, never interpolate client input.
            if (! preg_match('/^(JAV-)?[0-9]+$/i', $search)) {
                $query->whereRaw('1 = 0');
            } else {
                $query->whereRaw("('JAV-' || LPAD(CAST(participations.id AS TEXT), GREATEST(4, LENGTH(CAST(participations.id AS TEXT))), '0')) ILIKE ?", ['%'.$search.'%']);
            }
        }
        $direction = ($filters['direction'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        if (($filters['sort'] ?? 'started_at') === 'duration') {
            $query->orderByRaw("CASE WHEN completed_at >= started_at THEN EXTRACT(EPOCH FROM (completed_at - started_at)) END {$direction} NULLS LAST");
        } else {
            $query->orderBy('started_at', $direction);
        }

        return $query->orderBy('id', $direction);
    }
}
