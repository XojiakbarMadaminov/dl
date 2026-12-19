<?php

namespace Tests\Feature;

use App\Models\User;
use App\Modules\Organization\Actions\CreateOrganizationAction;
use App\Modules\Participation\Enums\ParticipationStatus;
use App\Modules\Participation\Models\Participation;
use App\Modules\Survey\Enums\SurveyStatus;
use App\Modules\Survey\Models\Survey;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RespondentSurveyTest extends TestCase
{
    use RefreshDatabase;

    private const URL = '/api/v1/respondent/surveys';

    private User $respondent;

    private Survey $survey;

    protected function setUp(): void
    {
        parent::setUp();

        $this->respondent = User::factory()->create();
        $owner = User::factory()->create();
        $organization = (new CreateOrganizationAction)->execute('Survey Org', $owner, '123456789');
        $this->survey = Survey::create([
            'organization_id' => $organization->id,
            'created_by' => $owner->id,
            'status' => SurveyStatus::ACTIVE,
            'default_locale' => 'uz',
            'locales' => ['uz', 'ru'],
            'title' => ['uz' => 'Xizmat sifati', 'ru' => 'Качество услуг'],
            'description' => ['uz' => 'Tavsif', 'ru' => 'Описание'],
            'welcome_message' => ['ru' => 'Добро пожаловать'],
            'internal_note' => 'Private',
            'published_at' => now(),
        ]);
    }

    public function test_both_endpoints_require_authentication(): void
    {
        $this->getJson(self::URL)->assertUnauthorized();
        $this->getJson(self::URL.'/'.$this->survey->id)->assertUnauthorized();
    }

    public function test_only_active_surveys_are_visible_and_browsing_is_read_only(): void
    {
        $this->actingAs($this->respondent);
        foreach (SurveyStatus::cases() as $status) {
            if ($status === SurveyStatus::ACTIVE) {
                continue;
            }

            $hidden = $this->survey->replicate()->fill(['status' => $status]);
            $hidden->save();
            $this->getJson(self::URL.'/'.$hidden->id)->assertNotFound()->assertJsonPath('error.code', 'NOT_FOUND');
        }

        $this->getJson(self::URL.'/999999')->assertNotFound();
        $item = [
            'id' => $this->survey->id,
            'title' => 'Качество услуг',
            'description' => 'Описание',
            'organization_name' => 'Survey Org',
            'survey_type' => null,
            'difficulty' => null,
            'duration_minutes' => null,
            'reward_uzs' => null,
            'remaining_slots' => null,
            'can_start' => true,
            'welcome_message' => 'Добро пожаловать',
            'locales' => ['uz', 'ru'],
            'default_locale' => 'uz',
            'locale' => 'ru',
            'published_at' => $this->survey->published_at->toIso8601String(),
            'participation_id' => null,
            'participation_status' => 'not_started',
        ];
        $this->getJson(self::URL.'?lang=ru')->assertOk()
            ->assertJsonPath('meta.total', 1)->assertJsonPath('meta.per_page', 20)
            ->assertJsonPath('data', [$item]);
        $this->getJson(self::URL.'/'.$this->survey->id.'?lang=ru')->assertOk()->assertExactJson(['data' => $item]);
        $this->getJson(self::URL.'/'.$this->survey->id.'?lang=en')->assertOk()
            ->assertJsonPath('data.locale', 'uz')->assertJsonPath('data.welcome_message', null);
        $this->assertDatabaseCount('participations', 0);
    }

    public function test_card_filters_match_the_prototype_boundaries_and_paginate_matches(): void
    {
        $this->actingAs($this->respondent);
        foreach ([[4, 'easy', 0], [5, 'easy', 45000], [15, 'easy', 55000], [16, 'hard', 120000], [10, 'medium', 60000]] as [$minutes, $difficulty, $amount]) {
            $this->survey->replicate()->fill([
                'duration_minutes' => $minutes,
                'difficulty' => $difficulty,
                'reward_uzs' => $amount,
            ])->save();
        }

        $this->getJson(self::URL.'?min_reward=0')->assertOk()->assertJsonPath('meta.total', 6);
        $this->getJson(self::URL.'?duration=under_5')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.duration_minutes', 4);
        $this->getJson(self::URL.'?duration=over_15')->assertOk()->assertJsonPath('meta.total', 1)
            ->assertJsonPath('data.0.duration_minutes', 16);
        $this->getJson(self::URL.'?min_reward=55000')->assertOk()->assertJsonPath('meta.total', 3);
        $page = $this->getJson(self::URL.'?duration=5_to_15&difficulty=easy&min_reward=45000&search=xizmat&participation_status=not_started&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.duration_minutes', 15);
        $this->getJson($page->json('links.next'))->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.duration_minutes', 5)->assertJsonPath('data.0.reward_uzs', 45000);
        $this->getJson(self::URL.'?duration=invalid&difficulty=unknown&min_reward=-1')->assertUnprocessable()
            ->assertJsonValidationErrors(['difficulty', 'duration', 'min_reward'], 'error.fields');
    }

    public function test_participation_state_and_saved_language_are_private_to_the_caller(): void
    {
        $participation = $this->participate($this->respondent, $this->survey, ParticipationStatus::IN_PROGRESS);
        $detail = self::URL.'/'.$this->survey->id;
        $this->actingAs(User::factory()->create());
        $this->getJson(self::URL)->assertOk()->assertJsonPath('data.0.participation_id', null)
            ->assertJsonPath('data.0.participation_status', 'not_started')->assertJsonPath('data.0.locale', 'uz');
        $this->getJson($detail)->assertOk()->assertJsonPath('data.participation_id', null)
            ->assertJsonPath('data.participation_status', 'not_started');

        $this->actingAs($this->respondent);
        foreach (ParticipationStatus::cases() as $status) {
            $participation->update(['status' => $status]);
            $this->getJson(self::URL.'?lang=uz')->assertOk()->assertJsonPath('data.0.participation_id', $participation->id)
                ->assertJsonPath('data.0.participation_status', $status->value)->assertJsonPath('data.0.locale', 'ru');
            $this->getJson($detail.'?lang=uz')->assertOk()->assertJsonPath('data.participation_id', $participation->id)
                ->assertJsonPath('data.participation_status', $status->value)->assertJsonPath('data.title', 'Качество услуг');
        }
        $this->assertTrue($participation->last_activity_at->equalTo($participation->fresh()->last_activity_at));
    }

    public function test_participation_filter_uses_only_the_callers_state_before_pagination(): void
    {
        $other = User::factory()->create();
        $this->actingAs($this->respondent);
        $unstarted = $this->survey->replicate();
        $unstarted->save();
        $this->participate($other, $unstarted, ParticipationStatus::COMPLETED);

        foreach (ParticipationStatus::cases() as $status) {
            $survey = $this->survey->replicate();
            $survey->save();
            $this->participate($this->respondent, $survey, $status);
            $this->getJson(self::URL.'?participation_status='.$status->value)->assertOk()
                ->assertJsonPath('meta.total', 1)
                ->assertJsonPath('data.0.id', $survey->id)
                ->assertJsonPath('data.0.participation_status', $status->value);
        }

        $this->getJson(self::URL)->assertOk()->assertJsonPath('meta.total', 4);
        $page = $this->getJson(self::URL.'?participation_status=not_started&per_page=1')->assertOk()
            ->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.id', $unstarted->id)
            ->assertJsonPath('data.0.participation_id', null);
        $this->getJson($page->json('links.next'))->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $this->survey->id)->assertJsonPath('data.0.participation_status', 'not_started');

        $this->actingAs($other)->getJson(self::URL.'?participation_status=in_progress')->assertOk()
            ->assertJsonPath('data', [])->assertJsonPath('meta.total', 0);
    }

    public function test_search_matches_only_the_displayed_title_using_the_saved_or_available_language(): void
    {
        $this->actingAs($this->respondent);
        $this->getJson(self::URL.'?search=%20IZmaT%20&lang=en')->assertOk()
            ->assertJsonPath('data.0.title', 'Xizmat sifati');
        $this->getJson(self::URL.'?search=Tavsif')->assertOk()->assertJsonPath('data', []);

        $search = rawurlencode('ЧЕСТ');
        $this->getJson(self::URL.'?search='.$search)->assertOk()->assertJsonPath('data', []);
        $this->getJson(self::URL.'?lang=ru&search='.$search)->assertOk()
            ->assertJsonPath('data.0.title', 'Качество услуг');

        $this->participate($this->respondent, $this->survey, ParticipationStatus::IN_PROGRESS);
        $this->getJson(self::URL.'?lang=uz&search='.$search)->assertOk()
            ->assertJsonPath('data.0.locale', 'ru')->assertJsonPath('data.0.id', $this->survey->id);
        $this->getJson(self::URL.'?lang=uz&search=Xizmat')->assertOk()->assertJsonPath('data', []);
    }

    public function test_search_combines_with_status_before_pagination_and_preserves_the_query(): void
    {
        $this->actingAs($this->respondent);
        $second = $this->survey->replicate();
        $second->save();
        $this->survey->replicate()->fill(['title' => ['uz' => 'Taklif', 'ru' => 'Предложение']])->save();
        $this->survey->replicate()->fill(['status' => SurveyStatus::PAUSED])->save();
        $started = $this->survey->replicate();
        $started->save();
        $this->participate($this->respondent, $started, ParticipationStatus::IN_PROGRESS);

        $page = $this->getJson(self::URL.'?lang=ru&search='.rawurlencode('услуг').'&participation_status=not_started&per_page=1')
            ->assertOk()->assertJsonPath('meta.total', 2)->assertJsonPath('data.0.id', $second->id);
        $this->getJson($page->json('links.next'))->assertOk()->assertJsonPath('meta.total', 2)
            ->assertJsonPath('data.0.id', $this->survey->id)->assertJsonPath('data.0.locale', 'ru');
    }

    public function test_search_treats_special_characters_literally_and_validates_the_input(): void
    {
        $this->actingAs($this->respondent);
        $this->survey->replicate()->fill(['title' => ['uz' => '50%_off', 'ru' => 'Скидка']])->save();
        foreach (['%', '_', '0'] as $term) {
            $this->getJson(self::URL.'?search='.rawurlencode($term))->assertOk()
                ->assertJsonPath('meta.total', 1)->assertJsonPath('data.0.title', '50%_off');
        }
        $this->getJson(self::URL.'?search=')->assertOk()->assertJsonPath('meta.total', 2);
        foreach (['search[]=foo', 'search='.str_repeat('a', 101)] as $query) {
            $this->getJson(self::URL.'?'.$query)->assertUnprocessable()
                ->assertJsonStructure(['error' => ['fields' => ['search']]]);
        }
    }

    public function test_invalid_participation_filters_are_rejected(): void
    {
        $this->actingAs($this->respondent);
        foreach (['participation_status=active', 'participation_status[]=completed'] as $query) {
            $this->getJson(self::URL.'?'.$query)->assertUnprocessable()
                ->assertJsonPath('error.code', 'VALIDATION_ERROR')
                ->assertJsonStructure(['error' => ['fields' => ['participation_status']]]);
        }
    }

    public function test_pagination_is_stable_and_retains_the_language(): void
    {
        $second = $this->survey->replicate();
        $second->save();
        $this->actingAs($this->respondent);
        $firstPage = $this->getJson(self::URL.'?lang=ru&per_page=1')->assertOk()
            ->assertJsonPath('data.0.id', $second->id)->assertJsonPath('meta.total', 2);
        $this->getJson($firstPage->json('links.next'))->assertOk()->assertJsonPath('meta.current_page', 2)
            ->assertJsonPath('data.0.id', $this->survey->id)->assertJsonPath('data.0.locale', 'ru');
    }

    public function test_invalid_pagination_and_languages_are_rejected(): void
    {
        $this->actingAs($this->respondent);
        $this->getJson(self::URL.'?page=0&per_page=101&lang=fr')->assertUnprocessable()
            ->assertJsonStructure(['error' => ['fields' => ['page', 'per_page', 'lang']]]);
        $this->getJson(self::URL.'/'.$this->survey->id.'?lang[]=ru')->assertUnprocessable()
            ->assertJsonPath('error.code', 'VALIDATION_ERROR');
    }

    private function participate(User $user, Survey $survey, ParticipationStatus $status): Participation
    {
        return Participation::create([
            'survey_id' => $survey->id,
            'user_id' => $user->id,
            'status' => $status,
            'locale' => 'ru',
            'started_at' => now()->subDay(),
            'last_activity_at' => now()->subDay(),
            'completed_at' => $status->isCompleted() ? now() : null,
        ]);
    }
}
