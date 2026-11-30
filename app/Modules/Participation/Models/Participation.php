<?php

namespace App\Modules\Participation\Models;

use App\Exceptions\ApiException;
use App\Models\User;
use App\Modules\Participation\Enums\ParticipationStatus;
use App\Modules\Results\Models\ParticipationQuestionState;
use App\Modules\Results\Models\ResultArea;
use App\Modules\Survey\Models\Survey;
use App\Modules\Survey\Models\SurveyPage;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * @property int $id
 * @property int $survey_id
 * @property int $user_id
 * @property string $locale
 * @property ParticipationStatus $status
 * @property int|null $current_page_id
 * @property array<int, int> $page_history
 * @property Carbon $started_at
 * @property Carbon|null $completed_at
 * @property Carbon $last_activity_at
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property int|null $region_id
 * @property int|null $local_area_id
 * @property string|null $gender
 * @property string|null $age_group
 * @property string|null $employment
 * @property string|null $income_band
 * @property string|null $device_type
 * @property string|null $channel
 * @property bool $is_test
 * @property bool $analytics_tracking
 */
class Participation extends Model
{
    use HasFactory;

    protected $fillable = [
        'survey_id',
        'user_id',
        'locale',
        'status',
        'current_page_id',
        'page_history',
        'started_at',
        'completed_at',
        'last_activity_at',
        'region_id', 'local_area_id', 'gender', 'age_group', 'employment', 'income_band',
        'device_type', 'channel', 'is_test', 'analytics_tracking',
    ];

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => ParticipationStatus::class,
            'page_history' => 'array',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'is_test' => 'boolean',
            'analytics_tracking' => 'boolean',
        ];
    }

    /**
     * @return BelongsTo<Survey, $this>
     */
    public function survey(): BelongsTo
    {
        return $this->belongsTo(Survey::class);
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * @return BelongsTo<SurveyPage, $this>
     */
    public function currentPage(): BelongsTo
    {
        return $this->belongsTo(SurveyPage::class, 'current_page_id');
    }

    /**
     * @return HasMany<Answer, $this>
     */
    public function answers(): HasMany
    {
        return $this->hasMany(Answer::class);
    }

    /** @return BelongsTo<ResultArea, $this> */
    public function region(): BelongsTo
    {
        return $this->belongsTo(ResultArea::class, 'region_id');
    }

    /** @return BelongsTo<ResultArea, $this> */
    public function localArea(): BelongsTo
    {
        return $this->belongsTo(ResultArea::class, 'local_area_id');
    }

    /** @return HasMany<ParticipationQuestionState, $this> */
    public function questionStates(): HasMany
    {
        return $this->hasMany(ParticipationQuestionState::class);
    }

    public function assertCanAcceptAnswers(): void
    {
        if ($this->status->isCompleted()) {
            throw new ApiException(
                message: 'Participation has already been completed.',
                errorCode: 'PARTICIPATION_ALREADY_COMPLETED',
                statusCode: 422,
            );
        }

        if (! $this->survey->status->isActive()) {
            throw new ApiException(
                message: 'Survey is no longer active.',
                errorCode: 'SURVEY_NOT_ACTIVE',
                statusCode: 422,
            );
        }
    }
}
