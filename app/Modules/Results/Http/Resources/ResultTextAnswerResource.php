<?php

namespace App\Modules\Results\Http\Resources;

use App\Modules\Participation\Models\Answer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin Answer */
class ResultTextAnswerResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'response_id' => 'JAV-'.str_pad((string) $this->participation_id, 4, '0', STR_PAD_LEFT),
            'text' => $this->text_value,
        ];
    }
}
