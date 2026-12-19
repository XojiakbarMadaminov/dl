<?php

namespace App\Modules\Participation\Queries;

use App\Models\User;
use App\Modules\Survey\Enums\SurveyStatus;
use App\Modules\Survey\Models\Survey;
use App\Modules\Survey\Models\SurveyQuestion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\JoinClause;

class RespondentSurveysQuery
{
    /**
     * @param  array{lang?: string, search?: string|null, participation_status?: string, difficulty?: string, duration?: string, min_reward?: int|string}  $filters
     * @return Builder<Survey>
     */
    public function forUser(User $user, array $filters): Builder
    {
        $lang = $filters['lang'] ?? null;
        $participationStatus = $filters['participation_status'] ?? null;
        $search = $filters['search'] ?? '';

        // Resolve the same language for the returned title and the search predicate.
        $localeSql = 'COALESCE(participations.locale, CASE WHEN jsonb_exists(surveys.locales, ?) THEN ?::text END, surveys.default_locale)';

        $query = Survey::query()
            ->where('surveys.status', SurveyStatus::ACTIVE)
            ->join('organizations', 'organizations.id', '=', 'surveys.organization_id')
            ->leftJoin('participations', function (JoinClause $join) use ($user) {
                $join->on('participations.survey_id', '=', 'surveys.id')
                    ->where('participations.user_id', $user->id);
            })
            ->select([
                'surveys.id', 'surveys.title', 'surveys.description', 'surveys.welcome_message',
                'surveys.locales', 'surveys.default_locale', 'surveys.published_at',
                'organizations.name as organization_name',
                'surveys.difficulty', 'surveys.duration_minutes', 'surveys.reward_uzs', 'surveys.participant_limit',
                'participations.id as participation_id',
                'participations.status as participation_status',
            ])
            ->selectRaw("$localeSql AS resolved_locale", [$lang, $lang])
            ->selectSub(
                SurveyQuestion::query()
                    ->join('survey_pages', 'survey_pages.id', '=', 'survey_questions.page_id')
                    ->whereColumn('survey_pages.survey_id', 'surveys.id')
                    ->selectRaw("CASE WHEN count(DISTINCT survey_questions.type) > 1 THEN 'mixed' ELSE min(survey_questions.type) END"),
                'survey_type'
            )
            ->withCount(['realParticipations' => fn ($q) => $q->whereNotNull('surveys.participant_limit')])
            ->orderByDesc('surveys.published_at')
            ->orderByDesc('surveys.id');

        if ($search !== '') {
            $query->whereRaw("strpos(lower(surveys.title ->> $localeSql), lower(?)) > 0", [$lang, $lang, $search]);
        }

        if (isset($filters['difficulty'])) {
            $query->where('surveys.difficulty', $filters['difficulty']);
        }

        match ($filters['duration'] ?? null) {
            'under_5' => $query->where('surveys.duration_minutes', '<', 5),
            '5_to_15' => $query->whereBetween('surveys.duration_minutes', [5, 15]),
            'over_15' => $query->where('surveys.duration_minutes', '>', 15),
            default => null,
        };

        if (($filters['min_reward'] ?? 0) > 0) {
            $query->where('surveys.reward_uzs', '>=', $filters['min_reward']);
        }

        return match ($participationStatus) {
            null => $query,
            'not_started' => $query->whereNull('participations.id'),
            default => $query->where('participations.status', $participationStatus),
        };
    }
}
