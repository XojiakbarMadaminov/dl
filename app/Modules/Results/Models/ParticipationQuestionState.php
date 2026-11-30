<?php

namespace App\Modules\Results\Models;

use App\Modules\Results\Enums\QuestionDisplayState;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

/**
 * @property int $participation_id
 * @property int $question_id
 * @property QuestionDisplayState $state
 * @property Carbon|null $shown_at
 */
class ParticipationQuestionState extends Model
{
    protected $fillable = ['participation_id', 'question_id', 'state', 'shown_at'];

    protected function casts(): array
    {
        return ['state' => QuestionDisplayState::class, 'shown_at' => 'datetime'];
    }
}
