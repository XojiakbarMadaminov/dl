<?php

namespace App\Modules\Results\Queries;

use App\Modules\Organization\Models\Organization;
use App\Modules\Survey\Models\Survey;
use Illuminate\Support\Carbon;

class ResultsOverviewQuery
{
    public function __construct(private SurveyParticipationsQuery $participations) {}

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function execute(Survey|Organization $scope, array $filters): array
    {
        $query = $this->participations->build($scope, $filters);
        $counts = (clone $query)->selectRaw("COUNT(*) AS started, COUNT(*) FILTER (WHERE status = 'completed') AS completed")
            ->selectRaw("AVG(EXTRACT(EPOCH FROM (completed_at - started_at))) FILTER (WHERE status = 'completed' AND completed_at >= started_at) AS average_duration")->first();
        $started = (int) $counts->getAttribute('started');
        $completed = (int) $counts->getAttribute('completed');
        $statuses = $filters['statuses'] ?? (isset($filters['status']) ? [$filters['status']] : []);
        $reason = count($statuses) === 1 ? 'ALL_STATUSES_REQUIRED' : ($started === 0 ? 'NO_DATA' : null);
        $average = $counts->getAttribute('average_duration');
        $audience = [];
        foreach (['region_id', 'age_group', 'gender', 'device_type'] as $dimension) {
            $audience[$dimension] = (clone $query)->where('status', 'completed')->select($dimension)->selectRaw('COUNT(*) AS total')->groupBy($dimension)->get()
                ->map(fn ($row) => ['value' => $row->getAttribute($dimension) ?? 'unknown', 'count' => (int) $row->getAttribute('total'), 'denominator' => $completed, 'percentage' => $completed ? (int) $row->getAttribute('total') / $completed * 100 : null])->all();
        }

        return [
            'survey_id' => $scope instanceof Survey ? $scope->id : ($filters['survey_id'] ?? null),
            'started_count' => $started, 'completed_count' => $completed, 'in_progress_count' => $started - $completed,
            'completion_rate' => $reason === null ? $completed / $started * 100 : null,
            'completion_rate_reason' => $reason, 'average_duration_seconds' => $average === null ? null : (float) $average,
            'trend' => $this->trend($scope, $filters), 'audience' => $audience,
            'target' => ['available' => false, 'reason' => 'TARGET_NOT_CONFIGURED'],
            'quotas' => ['available' => false, 'reason' => 'QUOTAS_NOT_CONFIGURED'],
            'drop_off' => ['available' => false, 'reason' => 'ABANDONMENT_NOT_RECORDED', 'data' => []],
        ];
    }

    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    private function trend(Survey|Organization $scope, array $filters): array
    {
        $period = $filters['trend_period'] ?? 'day';
        $sql = "date_trunc('{$period}', started_at AT TIME ZONE 'UTC' AT TIME ZONE 'Asia/Tashkent')::date";
        $groups = $this->participations->build($scope, $filters)->selectRaw("{$sql} AS bucket, COUNT(*) AS started, COUNT(*) FILTER (WHERE status = 'completed') AS completed")
            ->groupByRaw($sql)->orderBy('bucket')->get()->keyBy('bucket');
        if ($groups->isEmpty()) {
            return ['period' => $period, 'timezone' => 'Asia/Tashkent', 'data' => []];
        }
        $from = Carbon::parse($filters['started_from'] ?? $groups->keys()->first(), 'Asia/Tashkent');
        $to = Carbon::parse($filters['started_to'] ?? $groups->keys()->last(), 'Asia/Tashkent');
        if ($period === 'week') {
            $from->startOfWeek(Carbon::MONDAY);
            $to->startOfWeek(Carbon::MONDAY);
        }
        $data = [];
        while ($from <= $to) {
            $date = $from->toDateString();
            $group = $groups->get($date);
            $data[] = ['date' => $date, 'started_count' => (int) ($group?->getAttribute('started') ?? 0), 'completed_count' => (int) ($group?->getAttribute('completed') ?? 0)];
            $period === 'week' ? $from->addWeek() : $from->addDay();
        }

        return ['period' => $period, 'timezone' => 'Asia/Tashkent', 'data' => $data];
    }
}
