<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Organization\Actions\CreateOrganizationAction;
use App\Modules\Organization\Models\Organization;
use App\Modules\Participation\Actions\CompleteParticipationAction;
use App\Modules\Participation\Actions\SavePageAnswersAction;
use App\Modules\Participation\Actions\StartOrResumeParticipationAction;
use App\Modules\Participation\Models\Answer;
use App\Modules\Participation\Models\Participation;
use App\Modules\Results\Models\ResultArea;
use App\Modules\Survey\Enums\QuestionType;
use App\Modules\Survey\Enums\SurveyStatus;
use App\Modules\Survey\Models\Survey;
use App\Modules\Survey\Models\SurveyLogicRule;
use App\Modules\Survey\Models\SurveyPage;
use App\Modules\Survey\Models\SurveyQuestion;
use App\Modules\Survey\Models\SurveyQuestionOption;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

class ResultsModuleTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;

    private Organization $organization;

    private Survey $survey;

    private SurveyPage $page;

    private SurveyQuestion $question;

    private SurveyQuestionOption $yes;

    private SurveyQuestionOption $no;

    private string $base;

    protected function setUp(): void
    {
        parent::setUp();
        $this->owner = User::factory()->create();
        $this->organization = app(CreateOrganizationAction::class)->execute('Results', $this->owner, 'results-inn');
        $this->survey = Survey::create(['organization_id' => $this->organization->id, 'created_by' => $this->owner->id, 'status' => SurveyStatus::ACTIVE, 'default_locale' => 'uz', 'locales' => ['uz'], 'title' => ['uz' => 'Sinov']]);
        $this->page = SurveyPage::create(['survey_id' => $this->survey->id, 'position' => 1]);
        $this->question = SurveyQuestion::create(['page_id' => $this->page->id, 'position' => 1, 'type' => QuestionType::SINGLE_CHOICE, 'title' => ['uz' => 'Tanlang'], 'is_required' => false]);
        $this->yes = SurveyQuestionOption::create(['question_id' => $this->question->id, 'position' => 1, 'label' => ['uz' => 'Ha']]);
        $this->no = SurveyQuestionOption::create(['question_id' => $this->question->id, 'position' => 2, 'label' => ['uz' => 'Yo‘q']]);
        $this->base = '/api/v1/business/organizations/'.$this->organization->id.'/results';
        $this->actingAs($this->owner);
    }

    /** @param array<string, mixed> $attributes */
    private function participation(array $attributes = []): Participation
    {
        return Participation::create([
            'survey_id' => $this->survey->id, 'user_id' => User::factory()->participant()->create()->id,
            'locale' => 'uz', 'status' => 'completed', 'started_at' => '2026-10-01 19:00:00',
            'completed_at' => '2026-10-01 19:04:26', 'last_activity_at' => '2026-10-01 19:04:26', ...$attributes,
        ]);
    }

    private function answer(Participation $participation, ?SurveyQuestionOption $option = null): void
    {
        Answer::create(['participation_id' => $participation->id, 'question_id' => $this->question->id])->options()->attach(($option ?? $this->yes)->id);
    }

    /** @param array<string, mixed> $parameters */
    private function url(string $path, array $parameters = []): string
    {
        return $this->base.'/'.$path.'?'.http_build_query($parameters);
    }

    public function test_overview_fixture_and_tashkent_trend(): void
    {
        $region = ResultArea::create(['code' => 'fixture-region', 'name' => 'Fixture region', 'level' => 'region']);
        for ($i = 0; $i < 120; $i++) {
            $participation = $this->participation(['region_id' => $i < 118 ? $region->id : null, ...($i < 96 ? [] : ['status' => 'in_progress', 'completed_at' => null])]);
            $this->answer($participation, $i < 90 ? $this->yes : $this->no);
        }
        $this->participation(['is_test' => true]);
        $this->getJson($this->url('summary', ['started_from' => '2026-10-02', 'started_to' => '2026-10-02']))
            ->assertOk()->assertJsonPath('data.started_count', 120)->assertJsonPath('data.completed_count', 96)
            ->assertJsonPath('data.completion_rate', 80)->assertJsonPath('data.average_duration_seconds', 266)
            ->assertJsonPath('data.trend.data.0.date', '2026-10-02')->assertJsonPath('data.trend.data.0.started_count', 120)
            ->assertJsonPath('data.drop_off.available', false);
        $this->getJson($this->url('summary', ['trend_period' => 'week', 'started_from' => '2026-09-28', 'started_to' => '2026-10-12']))->assertOk()
            ->assertJsonPath('data.trend.data.0.date', '2026-09-28')->assertJsonPath('data.trend.data.0.started_count', 120)
            ->assertJsonPath('data.trend.data.1.date', '2026-10-05')->assertJsonPath('data.trend.data.1.started_count', 0);
        $this->getJson($this->url('geography'))->assertOk()->assertJsonPath('data.areas.0.started_count', 118)->assertJsonPath('data.areas.0.completed_count', 96)->assertJsonPath('data.unknown.started_count', 2)->assertJsonPath('data.unknown.completed_count', 0);
        $this->getJson($this->url('questions/'.$this->question->id, ['survey_id' => $this->survey->id]))->assertOk()->assertJsonPath('data.distribution.0.count', 90)->assertJsonPath('data.distribution.0.percentage', 75);
        $this->getJson($this->url('summary', ['started_from' => '2026-10-01', 'started_to' => '2026-10-01']))
            ->assertOk()->assertJsonPath('data.started_count', 0)->assertJsonPath('data.completion_rate', null);
    }

    public function test_single_status_disables_rate_and_missing_duration_is_not_zero(): void
    {
        $this->participation();
        $this->participation(['completed_at' => null]);
        $this->getJson($this->url('summary', ['statuses' => ['completed']]))->assertOk()
            ->assertJsonPath('data.completion_rate', null)->assertJsonPath('data.completion_rate_reason', 'ALL_STATUSES_REQUIRED')
            ->assertJsonPath('data.average_duration_seconds', 266);
    }

    public function test_shared_or_and_filters_search_and_csv_selection(): void
    {
        $one = $this->participation(['locale' => 'uz', 'device_type' => 'mobile']);
        $two = $this->participation(['locale' => 'ru', 'device_type' => 'mobile']);
        $this->participation(['locale' => 'en', 'device_type' => 'desktop']);
        $this->answer($one);
        $this->answer($two, $this->no);
        $filters = ['survey_id' => $this->survey->id, 'languages' => ['uz', 'ru'], 'device_types' => ['mobile']];
        $this->getJson($this->url('summary', $filters))->assertOk()->assertJsonPath('data.started_count', 2);
        $this->getJson($this->url('responses', $filters))->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('meta.per_page', 25)->assertJsonMissingPath('data.0.user');
        $this->getJson($this->url('questions/'.$this->question->id, $filters))->assertOk()->assertJsonPath('data.total_responses', 2)->assertJsonPath('data.distribution.0.percentage', 50);
        $search = 'jav-'.str_pad((string) $one->id, 4, '0', STR_PAD_LEFT);
        $this->getJson($this->url('responses', [...$filters, 'search' => $search]))->assertOk()->assertJsonPath('meta.total', 1);
        $this->getJson($this->url('summary', [...$filters, 'search' => $search]))->assertOk()->assertJsonPath('data.started_count', 2);
        $this->getJson($this->url('export-preview', [...$filters, 'search' => $search, 'include_search' => true]))->assertOk()->assertJsonPath('data.matched_count', 1)->assertJsonPath('data.search_applied', true);
        $csv = $this->get($this->url('export', [...$filters, 'search' => $search, 'include_search' => true]))->assertOk()->getContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString('Ha', $csv);
        $this->assertStringNotContainsString('User ID', $csv);
    }

    public function test_csv_label_locale_is_independent_of_participation_locale(): void
    {
        $this->yes->update(['label' => ['uz' => 'Ha', 'ru' => 'Да']]);
        $participation = $this->participation(['locale' => 'ru']);
        $this->answer($participation);
        $this->get($this->url('export', ['locale' => 'uz']))->assertOk()->assertSee('Ha')->assertDontSee('Да');
        $this->get($this->url('export', ['locale' => 'ru']))->assertOk()->assertSee('Да');
        $this->getJson($this->url('responses/'.$participation->id, ['locale' => 'uz']))->assertOk()->assertJsonPath('data.answers.0.selected_options.0.label', 'Да');
    }

    public function test_multiple_choice_percentages_use_answerers_and_unknown_metadata_filters(): void
    {
        $this->question->update(['type' => QuestionType::MULTIPLE_CHOICE]);
        $one = $this->participation();
        $two = $this->participation(['device_type' => 'mobile']);
        $answer = Answer::create(['participation_id' => $one->id, 'question_id' => $this->question->id]);
        $answer->options()->attach([$this->yes->id, $this->no->id]);
        $this->answer($two);
        $this->getJson($this->url('questions/'.$this->question->id, ['survey_id' => $this->survey->id]))->assertOk()
            ->assertJsonPath('data.total_responses', 2)->assertJsonPath('data.multiple_selections', true)
            ->assertJsonPath('data.distribution.0.percentage', 100)->assertJsonPath('data.distribution.1.percentage', 50);
        $this->getJson($this->url('summary', ['device_types' => ['unknown']]))->assertOk()->assertJsonPath('data.started_count', 1);
        $this->getJson($this->url('summary', ['device_types' => ['unknown', 'mobile']]))->assertOk()->assertJsonPath('data.started_count', 2);
    }

    public function test_rating_zero_is_a_valid_value_and_empty_average_remains_null(): void
    {
        $rating = SurveyQuestion::create(['page_id' => $this->page->id, 'position' => 2, 'type' => QuestionType::RATING, 'title' => ['uz' => 'Baho'], 'settings' => ['min' => 0, 'max' => 10]]);
        $filter = ['survey_id' => $this->survey->id];
        $this->getJson($this->url('questions/'.$rating->id, $filter))->assertOk()->assertJsonPath('data.average', null);
        $one = $this->participation();
        Answer::create(['participation_id' => $one->id, 'question_id' => $rating->id, 'number_value' => 0]);
        $this->getJson($this->url('questions/'.$rating->id, $filter))->assertOk()->assertJsonPath('data.average', 0)
            ->assertJsonPath('data.distribution.0.rating', 0)->assertJsonPath('data.distribution.0.count', 1)->assertJsonMissingPath('data.nps');
    }

    public function test_other_organization_resource_ids_never_expand_authorized_scope(): void
    {
        $otherOwner = User::factory()->create();
        $otherOrg = app(CreateOrganizationAction::class)->execute('Other', $otherOwner, 'other-results-inn');
        $otherSurvey = Survey::create(['organization_id' => $otherOrg->id, 'created_by' => $otherOwner->id, 'status' => SurveyStatus::ACTIVE, 'default_locale' => 'uz', 'locales' => ['uz'], 'title' => ['uz' => 'Private']]);
        $otherResponse = $this->participation(['survey_id' => $otherSurvey->id]);
        $this->getJson($this->url('summary', ['survey_id' => $otherSurvey->id]))->assertUnprocessable();
        $this->getJson($this->url('responses/'.$otherResponse->id))->assertNotFound();
        $this->getJson('/api/v1/business/organizations/'.$this->organization->id.'/surveys/'.$otherSurvey->id.'/results/summary')->assertUnprocessable();
        $this->getJson($this->url('export-preview', ['survey_id' => $otherSurvey->id]))->assertUnprocessable();
    }

    public function test_question_filter_and_invalid_parameters_are_not_silently_ignored(): void
    {
        $one = $this->participation();
        $this->answer($one);
        $this->participation();
        $filter = ['survey_id' => $this->survey->id, 'question_id' => $this->question->id, 'option_ids' => [$this->yes->id]];
        $this->getJson($this->url('summary', $filter))->assertOk()->assertJsonPath('data.started_count', 1);
        $this->getJson($this->url('summary', ['survey_id' => $this->survey->id, 'question_id' => $this->question->id]))->assertOk()->assertJsonPath('data.started_count', 2);
        foreach ([['surprise' => 1], ['statuses' => ['invalid']], ['status' => 'completed', 'statuses' => []], ['option_ids' => [999]], ['started_from' => '2026-11-02', 'started_to' => '2026-11-01'], ['region_ids' => [999]], ['segment_dimension' => 'device_type', 'segment_values' => [[], []]]] as $invalid) {
            $this->json('GET', $this->base.'/summary', $invalid)->assertUnprocessable();
        }
    }

    public function test_cross_organization_access_and_separate_permissions(): void
    {
        $participation = $this->participation();
        $other = User::factory()->create();
        $this->actingAs($other)->getJson($this->url('summary'))->assertForbidden();
        $this->actingAs($this->owner);
        Gate::before(fn ($user, $ability) => in_array($ability, ['viewResponses', 'exportResponses'], true) ? false : null);
        $this->getJson($this->url('summary'))->assertOk();
        $this->getJson($this->url('responses'))->assertForbidden();
        $this->getJson($this->url('responses/'.$participation->id))->assertForbidden();
        $this->getJson($this->url('export-preview'))->assertForbidden();
        $this->getJson($this->url('catalogue'))->assertOk()->assertJsonPath('data.capabilities.viewResponses', false);
    }

    public function test_segments_use_own_denominators_and_explain_filter_conflicts(): void
    {
        $one = $this->participation(['device_type' => 'mobile']);
        $two = $this->participation(['device_type' => 'desktop']);
        $this->answer($one);
        $this->answer($two, $this->no);
        $filter = ['survey_id' => $this->survey->id, 'segment_dimension' => 'device_type', 'segment_values' => ['mobile', 'desktop']];
        $this->getJson($this->url('questions/'.$this->question->id, $filter))->assertOk()
            ->assertJsonPath('data.comparison.segments.0.result.total_responses', 1)->assertJsonPath('data.comparison.differences.0.percentage_points', 100);
        $this->getJson($this->url('questions/'.$this->question->id, [...$filter, 'device_types' => ['mobile']]))->assertOk()
            ->assertJsonPath('data.comparison.segments.1.reason', 'EXCLUDED_BY_FILTER')->assertJsonPath('data.comparison.differences', []);
        $this->getJson($this->url('questions/'.$this->question->id, [...$filter, 'segment_values' => ['mobile', 'tablet']]))->assertOk()
            ->assertJsonPath('data.comparison.segments.1.result.total_responses', 0)->assertJsonPath('data.comparison.segments.1.result.distribution.0.percentage', null)->assertJsonPath('data.comparison.differences', []);
    }

    public function test_geography_fixture_metrics_and_unknown_buckets_reconcile(): void
    {
        $region = ResultArea::create(['code' => 'nam', 'name' => 'Namangan viloyati', 'level' => 'region']);
        foreach ([['Chust tumani', 4, 3], ['Namangan tumani', 3, 2], ['Namangan shahri', 1, 1]] as $i => [$name, $starts, $ends]) {
            $area = ResultArea::create(['code' => 'nam-'.$i, 'parent_id' => $region->id, 'name' => $name, 'level' => 'local']);
            for ($j = 0; $j < $starts; $j++) {
                $p = $this->participation(['region_id' => $region->id, 'local_area_id' => $area->id, ...($j < $ends ? [] : ['status' => 'in_progress', 'completed_at' => null])]);
                $this->answer($p);
            }
        }
        $this->participation(['status' => 'in_progress', 'completed_at' => null]);
        $this->getJson($this->url('geography'))->assertOk()->assertJsonPath('data.areas.0.started_count', 8)->assertJsonPath('data.areas.0.completed_count', 6)
            ->assertJsonPath('data.total.started_count', 9)->assertJsonPath('data.unknown.started_count', 1);
        $this->getJson($this->url('geography', ['parent_id' => $region->id, 'metric' => 'completion_rate']))->assertOk()->assertJsonPath('data.total.value', 75);
        $filter = ['survey_id' => $this->survey->id, 'metric' => 'option_share', 'metric_question_id' => $this->question->id, 'metric_option_id' => $this->yes->id];
        $this->getJson($this->url('geography', $filter))->assertOk()->assertJsonPath('data.areas.0.value', 100);
        $this->getJson($this->url('geography', [...$filter, 'question_id' => $this->question->id, 'option_ids' => [$this->yes->id]]))->assertOk()->assertJsonPath('data.reason', 'REMOVE_SAME_QUESTION_FILTER');
    }

    public function test_display_acknowledgement_is_owned_idempotent_and_not_assumed_from_delivery(): void
    {
        $respondent = User::factory()->participant()->create();
        $participation = app(StartOrResumeParticipationAction::class)->execute($this->survey, $respondent, null, 'Mozilla/5.0 iPhone Mobile');
        $this->assertSame('mobile', $participation->device_type);
        $this->assertSame('unknown', $participation->questionStates()->first()->state->value);
        $url = '/api/v1/respondent/participations/'.$participation->id.'/pages/'.$this->page->id.'/display';
        $this->postJson($url, ['question_ids' => [$this->question->id]])->assertForbidden();
        $this->actingAs($respondent)->postJson($url, ['question_ids' => [$this->question->id]])->assertOk();
        $first = $participation->questionStates()->first()->shown_at;
        $this->postJson($url, ['question_ids' => [$this->question->id]])->assertOk();
        $this->assertEquals($first, $participation->questionStates()->first()->shown_at);
        $this->assertSame(1, $participation->questionStates()->count());
        $this->postJson($url, ['question_ids' => [999]])->assertUnprocessable();
        app(StartOrResumeParticipationAction::class)->execute($this->survey, $respondent, null, 'Windows NT');
        $this->assertSame('mobile', $participation->fresh()->device_type);
        $this->actingAs($this->owner)->getJson($this->url('questions/'.$this->question->id, ['survey_id' => $this->survey->id]))->assertOk()->assertJsonPath('data.states.shown', 1)->assertJsonPath('data.states.unanswered', 1);
    }

    public function test_unknown_legacy_details_and_empty_export(): void
    {
        $this->getJson($this->url('export'))->assertUnprocessable()->assertJsonPath('error.code', 'NO_MATCHING_RESPONSES');
        $p = $this->participation();
        $this->getJson($this->url('responses/'.$p->id))->assertOk()->assertJsonPath('data.answers.0.display_state', 'unknown')->assertJsonPath('data.answers.0.answer_state', 'unknown')->assertJsonMissingPath('data.user');
    }

    public function test_results_json_resources_share_data_and_pagination_conventions(): void
    {
        $participation = $this->participation();
        $this->answer($participation);
        foreach (['catalogue', 'summary', 'geography', 'questions/'.$this->question->id, 'responses/'.$participation->id, 'export-preview'] as $endpoint) {
            $response = $this->getJson($this->url($endpoint, ['survey_id' => $this->survey->id]))->assertOk();
            $this->assertSame(['data'], array_keys($response->json()));
        }
        $page = $this->getJson($this->url('responses', ['survey_id' => $this->survey->id, 'languages' => ['uz'], 'per_page' => 1]))->assertOk()
            ->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta' => ['current_page', 'per_page', 'total']])
            ->assertJsonMissingPath('total')->assertJsonMissingPath('current_page');
        parse_str(parse_url($page->json('links.first'), PHP_URL_QUERY), $query);
        $this->assertSame((string) $this->survey->id, $query['survey_id']);
        $this->assertSame(['uz'], $query['languages']);
        $text = SurveyQuestion::create(['page_id' => $this->page->id, 'position' => 2, 'type' => QuestionType::SHORT_TEXT, 'title' => ['uz' => 'Izoh']]);
        $this->getJson($this->url('questions/'.$text->id.'/answers', ['survey_id' => $this->survey->id]))->assertOk()
            ->assertJsonStructure(['data', 'links' => ['first', 'last', 'prev', 'next'], 'meta' => ['current_page', 'per_page', 'total']]);
    }

    public function test_bundled_area_import_is_repeatable_and_geometry_matches_codes(): void
    {
        $this->artisan('results:import-areas')->assertSuccessful();
        $this->assertSame(14, ResultArea::where('level', 'region')->count());
        $this->assertSame(199, ResultArea::where('level', 'local')->count());
        $identity = ResultArea::where('level', 'local')->firstOrFail();
        $this->artisan('results:import-areas')->assertSuccessful();
        $this->assertSame($identity->id, ResultArea::where('code', $identity->code)->firstOrFail()->id);
        $this->assertNotNull($identity->parent_id);
        foreach ([1 => 'region', 2 => 'local'] as $level => $name) {
            $geometry = json_decode(file_get_contents(database_path('data/results/adm'.$level.'.geojson')), true, flags: JSON_THROW_ON_ERROR);
            $codes = ResultArea::where('level', $name)->pluck('code')->all();
            $this->assertEqualsCanonicalizing($codes, array_column($geometry['features'], 'id'));
            $this->assertSame('CC BY 3.0 IGO', $geometry['source']['license']);
            $this->get($this->url('geometry', ['geometry_level' => $name]))->assertOk()->assertHeader('Content-Type', 'application/geo+json');
        }
    }

    public function test_response_duration_sort_pagination_and_zero_search(): void
    {
        $slow = $this->participation(['completed_at' => '2026-10-01 19:10:00']);
        $fast = $this->participation();
        $this->participation(['status' => 'in_progress', 'completed_at' => null]);
        $this->getJson($this->url('responses', ['sort' => 'duration', 'direction' => 'asc', 'per_page' => 2]))->assertOk()
            ->assertJsonPath('data.0.id', $fast->id)->assertJsonPath('data.1.id', $slow->id)->assertJsonPath('meta.total', 3);
        $this->getJson($this->url('responses', ['sort' => 'duration', 'direction' => 'desc']))->assertOk()
            ->assertJsonPath('data.0.id', $slow->id)->assertJsonPath('data.2.duration_seconds', null);
        $label = 'JAV-'.str_pad((string) $fast->id, 4, '0', STR_PAD_LEFT);
        $this->getJson($this->url('responses', ['search' => $label]))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.id', $fast->id);
    }

    public function test_response_relationship_queries_do_not_grow_with_page_size(): void
    {
        $region = ResultArea::create(['code' => 'perf-region', 'name' => 'Region', 'level' => 'region']);
        $area = ResultArea::create(['code' => 'perf-local', 'parent_id' => $region->id, 'name' => 'Local', 'level' => 'local']);
        for ($i = 0; $i < 30; $i++) {
            $this->participation(['region_id' => $region->id, 'local_area_id' => $area->id]);
        }
        DB::enableQueryLog();
        try {
            $this->getJson($this->url('responses', ['per_page' => 1]))->assertOk();
            $small = count(DB::getQueryLog());
            DB::flushQueryLog();
            $this->getJson($this->url('responses', ['per_page' => 25]))->assertOk()->assertJsonCount(25, 'data');
            $large = count(DB::getQueryLog());
            $this->assertLessThanOrEqual($small + 1, $large, 'Loading 25 rows must not introduce per-row relationship queries.');
        } finally {
            DB::disableQueryLog();
            DB::flushQueryLog();
        }
        $csv = $this->get($this->url('export', ['per_page' => 1]))->assertOk()->getContent();
        $this->assertCount(31, preg_split('/\r?\n/', trim($csv)));
    }

    public function test_text_search_zero_answer_and_aggregate_export_privacy(): void
    {
        $text = SurveyQuestion::create(['page_id' => $this->page->id, 'position' => 2, 'type' => QuestionType::SHORT_TEXT, 'title' => ['uz' => 'Izoh']]);
        $one = $this->participation();
        $two = $this->participation();
        Answer::create(['participation_id' => $one->id, 'question_id' => $text->id, 'text_value' => '0']);
        Answer::create(['participation_id' => $two->id, 'question_id' => $text->id, 'text_value' => '<script>private text</script>']);
        $filters = ['survey_id' => $this->survey->id, 'text_search' => '0'];
        $this->getJson($this->url('questions/'.$text->id.'/answers', $filters))->assertOk()->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.text', '0');
        $this->getJson($this->url('responses/'.$one->id))->assertOk()->assertJsonPath('data.answers.1.text_value', '0')->assertJsonPath('data.answers.1.answer_state', 'answered');
        $csv = $this->get($this->url('export', ['survey_id' => $this->survey->id, 'export_type' => 'questions']))->assertOk()->getContent();
        $this->assertStringNotContainsString('private text', $csv);
        $this->assertStringContainsString('Denominator', $csv);
        Gate::before(fn ($user, $ability) => $ability === 'viewResponses' ? false : null);
        $this->getJson($this->url('questions/'.$text->id, ['survey_id' => $this->survey->id]))->assertOk()->assertJsonPath('data.total_responses', 2)->assertJsonPath('data.text_access', false)->assertJsonMissingPath('data.sample_answers');
        $this->getJson($this->url('questions/'.$text->id.'/answers', $filters))->assertForbidden();
    }

    public function test_branch_change_removes_answers_and_updates_persisted_states(): void
    {
        $secondPage = SurveyPage::create(['survey_id' => $this->survey->id, 'position' => 2]);
        $second = SurveyQuestion::create(['page_id' => $secondPage->id, 'position' => 1, 'type' => QuestionType::SHORT_TEXT, 'title' => ['uz' => 'Sabab']]);
        SurveyLogicRule::create([
            'survey_id' => $this->survey->id, 'action' => 'complete', 'source_page_id' => $this->page->id,
            'priority' => 1, 'match' => 'all', 'conditions' => [['question_id' => $this->question->id, 'operator' => 'equals', 'value' => $this->no->id]],
        ]);
        $user = User::factory()->participant()->create();
        $participation = app(StartOrResumeParticipationAction::class)->execute($this->survey, $user);
        app(SavePageAnswersAction::class)->execute($participation, $this->page, [$this->question->id => $this->yes->id]);
        $this->actingAs($user)->postJson('/api/v1/respondent/participations/'.$participation->id.'/pages/'.$secondPage->id.'/display', ['question_ids' => [$second->id]])->assertOk();
        app(SavePageAnswersAction::class)->execute($participation, $secondPage, [$second->id => 'obsolete']);
        app(SavePageAnswersAction::class)->execute($participation, $this->page, [$this->question->id => $this->no->id]);
        $this->assertFalse($participation->answers()->where('question_id', $second->id)->exists());
        $this->assertSame('skipped', $participation->questionStates()->where('question_id', $second->id)->firstOrFail()->state->value);
        app(CompleteParticipationAction::class)->execute($participation);
        $this->assertSame('skipped', $participation->questionStates()->where('question_id', $second->id)->firstOrFail()->state->value);
        $this->actingAs($this->owner)->getJson($this->url('responses/'.$participation->id))->assertOk()->assertJsonPath('data.answers.1.display_state', 'skipped')->assertJsonPath('data.answers.1.text_value', null);
        $this->get($this->url('export'))->assertOk()->assertDontSee('obsolete');
    }

    public function test_previously_displayed_future_question_becomes_skipped_during_an_unfinished_route_change(): void
    {
        $secondPage = SurveyPage::create(['survey_id' => $this->survey->id, 'position' => 2]);
        SurveyQuestion::create(['page_id' => $secondPage->id, 'position' => 1, 'type' => QuestionType::SHORT_TEXT, 'title' => ['uz' => 'Ikkinchi']]);
        $thirdPage = SurveyPage::create(['survey_id' => $this->survey->id, 'position' => 3]);
        $conditional = SurveyQuestion::create(['page_id' => $thirdPage->id, 'position' => 1, 'type' => QuestionType::SHORT_TEXT, 'title' => ['uz' => 'Shartli']]);
        SurveyQuestion::create(['page_id' => $thirdPage->id, 'position' => 2, 'type' => QuestionType::SHORT_TEXT, 'title' => ['uz' => 'Doimiy']]);
        SurveyLogicRule::create(['survey_id' => $this->survey->id, 'action' => 'show_question', 'target_question_id' => $conditional->id, 'priority' => 1, 'match' => 'all', 'conditions' => [['question_id' => $this->question->id, 'operator' => 'equals', 'value' => $this->yes->id]]]);
        $user = User::factory()->participant()->create();
        $participation = app(StartOrResumeParticipationAction::class)->execute($this->survey, $user);
        app(SavePageAnswersAction::class)->execute($participation, $this->page, [$this->question->id => $this->yes->id]);
        app(SavePageAnswersAction::class)->execute($participation, $secondPage, []);
        $this->actingAs($user)->postJson('/api/v1/respondent/participations/'.$participation->id.'/pages/'.$thirdPage->id.'/display', ['question_ids' => [$conditional->id]])->assertOk();
        app(SavePageAnswersAction::class)->execute($participation, $thirdPage, [$conditional->id => 'old']);
        app(SavePageAnswersAction::class)->execute($participation, $this->page, [$this->question->id => $this->no->id]);
        $this->assertSame($secondPage->id, $participation->fresh()->current_page_id);
        $this->assertSame('skipped', $participation->questionStates()->where('question_id', $conditional->id)->firstOrFail()->state->value);
        $this->assertFalse($participation->answers()->where('question_id', $conditional->id)->exists());
    }
}
