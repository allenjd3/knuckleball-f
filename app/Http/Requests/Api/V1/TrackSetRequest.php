<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\SetGoalType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class TrackSetRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('track', $this->route('set'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'goal_type' => ['nullable', Rule::enum(SetGoalType::class)],
            'is_public' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'goal_type.enum' => 'Goal must be signed_ttm or base_collection.',
        ];
    }
}
