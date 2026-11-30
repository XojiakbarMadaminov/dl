<?php

namespace App\Modules\Results\Http\Resources;

use App\Modules\Participation\Models\Participation;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ResultResponseResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        /** @var Participation $participation */
        $participation = $this->resource;
        $duration = $participation->completed_at && $participation->completed_at >= $participation->started_at
            ? $participation->started_at->diffInSeconds($participation->completed_at) : null;

        return [
            'id' => $participation->id, 'response_id' => 'JAV-'.str_pad((string) $participation->id, 4, '0', STR_PAD_LEFT),
            'survey_id' => $participation->survey_id,
            'survey_title' => $participation->survey->title[$request->input('locale', $participation->survey->default_locale)] ?? $participation->survey->title[$participation->survey->default_locale] ?? '',
            'locale' => $participation->locale, 'status' => $participation->status->value,
            'started_at' => $participation->started_at->toIso8601String(), 'completed_at' => $participation->completed_at?->toIso8601String(),
            'duration_seconds' => $duration, 'timezone' => 'Asia/Tashkent',
            'region_id' => $participation->region_id, 'region' => $participation->region?->name,
            'local_area_id' => $participation->local_area_id, 'local_area' => $participation->localArea?->name,
            'device_type' => $participation->device_type, 'channel' => $participation->channel,
        ];
    }
}
