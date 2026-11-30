<?php

namespace App\Modules\Results\Queries;

class ResultsGeometryQuery
{
    public function path(string $level): string
    {
        return database_path('data/results/'.($level === 'local' ? 'adm2' : 'adm1').'.geojson');
    }
}
