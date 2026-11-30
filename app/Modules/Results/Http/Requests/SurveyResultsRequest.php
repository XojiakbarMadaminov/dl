<?php

namespace App\Modules\Results\Http\Requests;

use App\Modules\Organization\Models\Organization;
use App\Modules\Results\Models\ResultArea;
use App\Modules\Survey\Enums\QuestionType;
use App\Modules\Survey\Models\Survey;
use App\Modules\Survey\Models\SurveyQuestion;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

class SurveyResultsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organization = $this->route('organization');

        return $organization instanceof Organization && ($this->user()?->can('viewResults', $organization) ?? false);
    }

    public function rules(): array
    {
        $rules = [
            'survey_id' => ['nullable', 'integer', 'min:1'],
            'status' => ['sometimes', Rule::in(['in_progress', 'completed'])],
            'participation_locale' => ['sometimes', 'string', Rule::in(['uz', 'ru', 'en'])],
            'locale' => ['sometimes', 'string', Rule::in(['uz', 'ru', 'en'])],
            'statuses' => ['sometimes', 'array', 'list', 'max:2'],
            'statuses.*' => ['string', 'distinct', Rule::in(['in_progress', 'completed'])],
            'languages' => ['sometimes', 'array', 'list', 'max:3'],
            'languages.*' => ['string', 'distinct', Rule::in(['uz', 'ru', 'en'])],
            'started_from' => ['nullable', 'required_with:started_to', 'date_format:Y-m-d'],
            'started_to' => ['nullable', 'required_with:started_from', 'date_format:Y-m-d', 'after_or_equal:started_from'],
            'timezone' => ['sometimes', Rule::in(['Asia/Tashkent'])],
            'question_id' => ['nullable', 'integer', 'min:1'],
            'option_ids' => ['sometimes', 'array', 'list', 'max:100'],
            'option_ids.*' => ['integer', 'distinct', 'min:1'],
            'search' => ['nullable', 'string', 'max:100'],
            'text_search' => ['nullable', 'string', 'max:200'],
            'catalogue_search' => ['nullable', 'string', 'max:100'],
            'sort' => ['sometimes', Rule::in(['started_at', 'duration'])],
            'direction' => ['sometimes', Rule::in(['asc', 'desc'])],
            'page' => ['sometimes', 'integer', 'min:1'],
            'per_page' => ['sometimes', 'integer', 'min:1', 'max:100'],
            'trend_period' => ['sometimes', Rule::in(['day', 'week'])],
            'parent_id' => ['nullable', 'integer', 'min:1'],
            'metric' => ['sometimes', Rule::in(['completed_count', 'completion_rate', 'option_share'])],
            'geometry_level' => ['sometimes', Rule::in(['region', 'local'])],
            'metric_question_id' => ['nullable', 'required_if:metric,option_share', 'integer', 'min:1'],
            'metric_option_id' => ['nullable', 'required_if:metric,option_share', 'integer', 'min:1'],
            'export_type' => ['sometimes', Rule::in(['responses', 'questions'])],
            'format' => ['sometimes', Rule::in(['csv'])],
            'include_search' => ['sometimes', 'boolean'],
            'segment_dimension' => ['nullable', Rule::in(['region_id', 'local_area_id', 'gender', 'age_group', 'employment', 'income_band', 'device_type', 'channel', 'locale'])],
            'segment_values' => ['required_with:segment_dimension', 'array', 'list', 'size:2'],
            'segment_values.*' => ['required', 'distinct'],
        ];
        foreach (['region_ids', 'local_area_ids'] as $field) {
            $rules[$field] = ['sometimes', 'array', 'list', 'max:100'];
            $rules[$field.'.*'] = ['required', 'distinct', 'regex:/^(unknown|[1-9][0-9]*)$/'];
        }
        foreach (config('results.categories') as $field => $values) {
            $rules[$field.'s'] = ['sometimes', 'array', 'list', 'max:100'];
            $rules[$field.'s.*'] = ['string', 'distinct', Rule::in([...$values, 'unknown'])];
        }

        return $rules;
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }
            $allowed = array_map(fn ($key) => explode('.', $key)[0], array_keys($this->rules()));
            foreach (array_diff(array_keys($this->all()), $allowed) as $key) {
                $validator->errors()->add($key, 'Unsupported results parameter.');
            }
            foreach (['status' => 'statuses', 'participation_locale' => 'languages'] as $old => $new) {
                if ($this->has($old) && $this->has($new)) {
                    $validator->errors()->add($new, 'Do not combine legacy and array filters.');
                }
            }
            $organization = $this->route('organization');
            $survey = $this->selectedSurvey();
            if (($survey && $survey->organization_id !== $organization->id) || ($this->filled('survey_id') && ! $survey)) {
                $validator->errors()->add('survey_id', 'Survey does not belong to this organization.');
            }
            if ($this->route('survey') && $this->filled('survey_id') && (int) $this->input('survey_id') !== $survey?->id) {
                $validator->errors()->add('survey_id', 'Survey filter conflicts with the route.');
            }
            foreach (['region_ids' => 'region', 'local_area_ids' => 'local'] as $key => $level) {
                foreach ($this->input($key, []) as $id) {
                    if ($id !== 'unknown' && ! ResultArea::whereKey($id)->where('level', $level)->exists()) {
                        $validator->errors()->add($key, 'Unknown area or wrong administrative level.');
                    }
                }
            }
            $regions = $this->input('region_ids', []);
            foreach ($this->input('local_area_ids', []) as $id) {
                if ($id !== 'unknown' && $regions !== [] && ! in_array((string) ResultArea::find($id)?->parent_id, array_map('strval', $regions), true)) {
                    $validator->errors()->add('local_area_ids', 'Local area is outside selected regions.');
                }
            }
            if ($this->filled('parent_id') && ! ResultArea::whereKey($this->input('parent_id'))->exists()) {
                $validator->errors()->add('parent_id', 'Unknown parent area.');
            }
            if ($this->input('option_ids', []) !== [] || $this->filled('question_id')) {
                $question = $this->choiceQuestion($survey, $this->input('question_id'));
                if (! $question) {
                    $validator->errors()->add('question_id', 'Select a choice question in one survey.');
                } elseif ($question->options()->whereIn('id', $this->input('option_ids', []))->count() !== count($this->input('option_ids', []))) {
                    $validator->errors()->add('option_ids', 'An option does not belong to the question.');
                }
            }
            if ($this->input('metric') === 'option_share') {
                $question = $this->choiceQuestion($survey, $this->input('metric_question_id'));
                if (! $question || ! $question->options()->whereKey($this->input('metric_option_id'))->exists()) {
                    $validator->errors()->add('metric_option_id', 'Select a valid question and option in one survey.');
                }
            }
            if ($this->filled('segment_dimension')) {
                if (! $survey) {
                    $validator->errors()->add('segment_dimension', 'Select one survey to compare segments.');
                }
                $dimension = $this->input('segment_dimension');
                foreach ($this->input('segment_values', []) as $value) {
                    $valid = match ($dimension) {
                        'region_id', 'local_area_id' => $value === 'unknown' || (is_scalar($value) && ctype_digit((string) $value) && ResultArea::whereKey($value)->where('level', $dimension === 'region_id' ? 'region' : 'local')->exists()),
                        'locale' => in_array($value, ['uz', 'ru', 'en'], true),
                        default => in_array($value, [...config('results.categories.'.$dimension, []), 'unknown'], true),
                    };
                    if (! $valid) {
                        $validator->errors()->add('segment_values', 'Invalid segment value.');
                    }
                }
            } elseif ($this->has('segment_values')) {
                $validator->errors()->add('segment_dimension', 'Select a segment dimension.');
            }
            if ($this->input('export_type') === 'questions' && ! $survey) {
                $validator->errors()->add('survey_id', 'Question export requires one survey.');
            }
        });
    }

    public function selectedSurvey(): ?Survey
    {
        $route = $this->route('survey');

        return $route instanceof Survey ? $route : ($this->filled('survey_id') ? Survey::find($this->input('survey_id')) : null);
    }

    /** @return array<string, mixed> */
    public function filters(): array
    {
        $filters = $this->validated();
        if (isset($filters['status'])) {
            $filters['statuses'] = [$filters['status']];
        }
        if (isset($filters['participation_locale'])) {
            $filters['languages'] = [$filters['participation_locale']];
        }

        return $filters;
    }

    /** @return array<string, array<string, mixed>> */
    public function queryParameters(): array
    {
        $parameters = [];
        foreach ($this->rules() as $key => $rules) {
            $parameters[$key] = ['description' => 'Optional Results query parameter; see docs/API-RESULTS.md for scope and validation rules.', 'example' => in_array('array', $rules, true) ? [] : null];
        }
        $parameters['survey_id']['description'] = 'Select one authorized survey; omit for all surveys in this organization. Required for question/segment analysis.';
        $parameters['search']['description'] = 'Response ID substring (for example JAV-0090 or 0090). Applies to the response list only, unless include_search=1 is used for response export.';
        $parameters['locale']['description'] = 'Display language for labels; independent of stored participation languages.';
        $parameters['started_from']['description'] = 'Inclusive Asia/Tashkent start date, YYYY-MM-DD. Supply with started_to.';
        $parameters['started_to']['description'] = 'Inclusive Asia/Tashkent end date, YYYY-MM-DD. Supply with started_from.';
        $parameters['segment_values']['description'] = 'Exactly two different values of segment_dimension; requires one survey.';

        return $parameters;
    }

    private function choiceQuestion(?Survey $survey, mixed $id): ?SurveyQuestion
    {
        return $survey?->questions()->where('survey_questions.id', $id)
            ->whereIn('type', [QuestionType::SINGLE_CHOICE, QuestionType::MULTIPLE_CHOICE])->first();
    }
}
