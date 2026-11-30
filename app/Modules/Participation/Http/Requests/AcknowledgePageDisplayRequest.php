<?php

namespace App\Modules\Participation\Http\Requests;

use App\Modules\Participation\Models\Participation;
use Illuminate\Foundation\Http\FormRequest;

class AcknowledgePageDisplayRequest extends FormRequest
{
    public function authorize(): bool
    {
        $participation = $this->route('participation');

        return $participation instanceof Participation && $this->user()?->id === $participation->user_id;
    }

    public function rules(): array
    {
        return ['question_ids' => ['required', 'array', 'list', 'max:100'], 'question_ids.*' => ['integer', 'min:1', 'distinct']];
    }

    /** @return array<string, array<string, mixed>> */
    public function bodyParameters(): array
    {
        return ['question_ids' => ['description' => 'IDs of visible current-page questions actually rendered; retries do not change the initial shown time.', 'example' => [101, 102]]];
    }
}
