<?php

namespace App\Modules\Results\Http\Resources;

use Illuminate\Http\Resources\Json\ResourceCollection;

class ResultsResponsePageResource extends ResourceCollection
{
    public $collects = ResultResponseResource::class;
}
