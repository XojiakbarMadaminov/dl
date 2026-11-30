<?php

namespace App\Modules\Results\Actions;

use App\Modules\Results\Models\ResultArea;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ImportResultAreasAction
{
    /** @param array<string, mixed> $payload */
    public function execute(array $payload): int
    {
        Validator::make($payload, [
            'source' => ['required', 'array'],
            'source.name' => ['required', 'string', 'max:255'],
            'source.url' => ['required', 'url', 'max:2048'],
            'source.version' => ['required', 'string', 'max:255'],
            'source.license' => ['required', 'string', 'max:255'],
            'source.attribution' => ['required', 'string', 'max:2000'],
            'areas' => ['required', 'array', 'list', 'max:10000'],
            'areas.*.code' => ['required', 'string', 'distinct', 'max:100'],
            'areas.*.parent_code' => ['nullable', 'string', 'max:100'],
            'areas.*.name' => ['required', 'string', 'max:255'],
            'areas.*.level' => ['required', 'in:region,local'],
            'areas.*.geometry_id' => ['nullable', 'string', 'max:255'],
        ])->validate();

        return DB::transaction(function () use ($payload): int {
            // Parent identities are imported before children; unknown/cyclic references fail atomically.
            $areas = collect($payload['areas'])->sortBy(fn ($area) => $area['level'] === 'region' ? 0 : 1);
            foreach ($areas as $area) {
                $parent = empty($area['parent_code']) ? null : ResultArea::where('code', $area['parent_code'])->where('level', 'region')->first();
                if (($area['level'] === 'local' && ! $parent) || ($area['level'] === 'region' && ! empty($area['parent_code']))) {
                    throw ValidationException::withMessages(['areas' => 'Invalid parent relationship.']);
                }
                $existing = ResultArea::where('code', $area['code'])->lockForUpdate()->first();
                if ($existing && ($existing->parent_id !== $parent?->id || $existing->level !== $area['level'])) {
                    throw ValidationException::withMessages(['areas' => 'An existing area identity cannot be reparented or change level.']);
                }
                ResultArea::updateOrCreate(['code' => $area['code']], [
                    'parent_id' => $parent?->id, 'name' => $area['name'], 'level' => $area['level'],
                    'geometry_id' => $area['geometry_id'] ?? null, 'source' => $payload['source'],
                ]);
            }

            return $areas->count();
        });
    }
}
