<?php

namespace App\Modules\Results\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ResultsPayloadResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resource;
    }
}
