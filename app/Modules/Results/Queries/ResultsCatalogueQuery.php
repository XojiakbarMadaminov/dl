<?php

namespace App\Modules\Results\Queries;

use App\Modules\Organization\Models\Organization;
use App\Modules\Results\Models\ResultArea;
use App\Modules\Survey\Models\Survey;

class ResultsCatalogueQuery
{
    /** @param array<string, mixed> $filters
     * @return array<string, mixed>
     */
    public function execute(Organization $organization, ?Survey $survey, array $filters): array
    {
        $areas = ResultArea::with('parent')->when(isset($filters['parent_id']), fn ($q) => $q->where('parent_id', $filters['parent_id']))
            ->when(! empty($filters['catalogue_search']), fn ($q) => $q->whereRaw('POSITION(LOWER(?) IN LOWER(name)) > 0', [$filters['catalogue_search']]))
            ->orderBy('name')->orderBy('id')->get()->map(fn ($area) => [
                'id' => $area->id, 'parent_id' => $area->parent_id, 'parent_name' => $area->parent?->name,
                'code' => $area->code, 'name' => $area->name, 'level' => $area->level, 'geometry_id' => $area->geometry_id, 'source' => $area->source,
            ])->all();
        $questions = [];
        if ($survey) {
            $survey->load('pages.questions.options');
            $locale = $filters['locale'] ?? $survey->default_locale;
            foreach ($survey->pages->sortBy('position') as $page) {
                foreach ($page->questions->sortBy('position') as $question) {
                    $title = $question->title[$locale] ?? $question->title[$survey->default_locale] ?? '';
                    if (! empty($filters['catalogue_search']) && ! str_contains(mb_strtolower($title), mb_strtolower($filters['catalogue_search']))) {
                        continue;
                    }
                    $questions[] = [
                        'id' => $question->id, 'type' => $question->type->value, 'title' => $title,
                        'page_id' => $page->id, 'position' => $question->position,
                        'options' => $question->options->map(fn ($o) => ['id' => $o->id, 'label' => $o->label[$locale] ?? $o->label[$survey->default_locale] ?? ''])->all(),
                    ];
                }
            }
        }

        return [
            'surveys' => Survey::where('organization_id', $organization->id)->orderByDesc('id')->get()->map(fn ($s) => ['id' => $s->id, 'title' => $s->title[$filters['locale'] ?? $s->default_locale] ?? $s->title[$s->default_locale] ?? ''])->all(),
            'areas' => $areas, 'questions' => $questions,
            'languages' => ['uz', 'ru', 'en'], 'categories' => config('results.categories'),
            'unknown_value' => 'unknown',
            'availability' => ['areas' => ResultArea::exists(), 'employment' => config('results.categories.employment') !== [], 'income_band' => config('results.categories.income_band') !== [], 'nps' => false, 'matrix' => false],
        ];
    }
}
