<?php

namespace App\Modules\Participation\Http\Resources;

use App\Modules\Survey\Models\Survey;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @mixin Survey
 *
 * @property-read int|null $participation_id
 * @property-read string|null $participation_status
 * @property-read string $resolved_locale
 * @property-read string $organization_name
 * @property-read string|null $survey_type
 * @property-read int $real_participations_count
 */
class RespondentSurveyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $locale = $this->resolved_locale;
        $remaining = $this->participant_limit === null ? null : max(0, $this->participant_limit - $this->real_participations_count);

        return [
            'id' => $this->id,
            'title' => $this->title[$locale],
            'description' => $this->description[$locale] ?? null,
            'organization_name' => $this->organization_name,
            'survey_type' => $this->survey_type,
            'difficulty' => $this->difficulty?->value,
            'duration_minutes' => $this->duration_minutes,
            'reward_uzs' => $this->reward_uzs,
            'remaining_slots' => $remaining,
            'can_start' => $this->participation_id === null && $remaining !== 0,
            'welcome_message' => $this->welcome_message[$locale] ?? null,
            'locales' => $this->locales,
            'default_locale' => $this->default_locale,
            'locale' => $locale,
            'published_at' => $this->published_at?->toIso8601String(),
            'participation_id' => $this->participation_id,
            'participation_status' => $this->participation_status ?? 'not_started',
        ];
    }
}
