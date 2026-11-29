<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\TtmStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateUserCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('update', $this->route('card'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'player_id' => ['sometimes', 'nullable', 'integer', 'exists:players,id'],
            'card_set_id' => ['sometimes', 'nullable', 'integer', 'exists:sets,id'],
            'card_number' => ['sometimes', 'nullable', 'string', 'max:40'],
            'parallel' => ['sometimes', 'nullable', 'string', 'max:120'],
            'rarity_label' => ['sometimes', 'nullable', 'string', 'max:120'],
            'ttm_status' => ['sometimes', Rule::enum(TtmStatus::class)],
            'storage_location' => ['sometimes', 'nullable', 'string', 'max:120'],
            'is_featured' => ['sometimes', 'boolean'],
            'is_for_sale_or_trade' => ['sometimes', 'boolean'],
            'trade_sale_note' => ['sometimes', 'nullable', 'string', 'max:255'],
            'asking_price' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'estimated_raw_value' => ['sometimes', 'nullable', 'numeric', 'min:0', 'max:999999.99'],
            'front_image' => ['sometimes', 'nullable', 'image', 'max:10240'],
            'back_image' => ['sometimes', 'nullable', 'image', 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'ttm_status.enum' => 'Status must be unsigned, sent, signed or rts.',
        ];
    }
}
