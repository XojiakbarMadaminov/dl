<?php

namespace App\Modules\Results\Http\Documentation;

use Knuckles\Camel\Output\OutputEndpointData;
use Knuckles\Scribe\Writing\OpenApiSpecGenerators\OpenApiGenerator;

class ResultsOpenApiGenerator extends OpenApiGenerator
{
    public function pathItem(array $pathItem, array $groupedEndpoints, OutputEndpointData $endpoint): array
    {
        if (! str_contains($endpoint->uri, '/results/')) {
            return $pathItem;
        }
        if (str_ends_with($endpoint->uri, '/geometry')) {
            $content = $pathItem['responses']['200']['content']['application/json'] ?? ['schema' => ['type' => 'object']];
            $pathItem['responses']['200'] = ['description' => 'Licensed source GeoJSON', 'content' => ['application/geo+json' => $content]];
        } elseif (str_ends_with($endpoint->uri, '/export')) {
            $pathItem['responses']['200'] = ['description' => 'UTF-8 CSV attachment', 'content' => ['text/csv' => ['schema' => ['type' => 'string']]]];
        } elseif (str_ends_with($endpoint->uri, '/summary')) {
            foreach (['completion_rate', 'average_duration_seconds'] as $field) {
                if (isset($pathItem['responses']['200']['content']['application/json']['schema']['properties']['data']['properties'][$field])) {
                    $pathItem['responses']['200']['content']['application/json']['schema']['properties']['data']['properties'][$field]['type'] = 'number';
                    $pathItem['responses']['200']['content']['application/json']['schema']['properties']['data']['properties'][$field]['nullable'] = true;
                }
            }
        }

        return $pathItem;
    }
}
