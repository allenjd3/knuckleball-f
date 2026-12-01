<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreChecklistItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('contribute', $this->route('set'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'card_number' => [
                'required', 'string', 'max:40',
                Rule::unique('set_checklist_items', 'card_number')
                    ->where('card_set_id', $this->route('set')->id)
                    ->where('parallel', $this->input('parallel') ?: 'Base'),
            ],
            'player_id' => ['nullable', 'integer', 'exists:players,id'],
            'player_name' => ['required_without:player_id', 'nullable', 'string', 'max:255'],
            'parallel' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'card_number.unique' => 'That card number is already on the checklist.',
            'player_name.required_without' => 'Choose a player or enter the name printed on the card.',
        ];
    }
}
