<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StorePackItemRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('addItem', $this->route('pack'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'player_id' => ['required_without:card_set_id', 'nullable', 'integer', 'exists:players,id'],
            'card_set_id' => ['nullable', 'integer', 'exists:sets,id'],
            'card_number' => ['nullable', 'string', 'max:40'],
            'notes' => ['nullable', 'string', 'max:1000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'player_id.required_without' => 'Pick a player or a specific card to add to this pack.',
        ];
    }
}
