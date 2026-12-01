<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\CollectionItemType;
use App\Enums\TtmStatus;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreUserCardRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'item_type' => ['nullable', Rule::enum(CollectionItemType::class)],
            'story_note' => ['nullable', 'string', 'max:1000'],
            'is_custom_private' => ['nullable', 'boolean'],
            'player_id' => ['nullable', 'integer', 'exists:players,id'],
            'player_name' => ['required_without:player_id', 'nullable', 'string', 'max:255'],
            'card_set_id' => ['nullable', 'integer', 'exists:sets,id'],
            'year' => ['nullable', 'integer', 'between:1860,2100'],
            'brand' => ['nullable', 'string', 'max:120'],
            'set_name' => ['nullable', 'string', 'max:255'],
            'card_number' => ['nullable', 'string', 'max:40'],
            'parallel' => ['nullable', 'string', 'max:120'],
            'rarity_label' => ['nullable', 'string', 'max:120'],
            'ttm_status' => ['nullable', Rule::enum(TtmStatus::class)],
            'storage_location' => ['nullable', 'string', 'max:120'],
            'is_featured' => ['nullable', 'boolean'],
            'is_for_sale_or_trade' => ['nullable', 'boolean'],
            'trade_sale_note' => ['nullable', 'string', 'max:255'],
            'asking_price' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'estimated_raw_value' => ['nullable', 'numeric', 'min:0', 'max:999999.99'],
            'front_image' => ['nullable', 'image', 'max:10240'],
            'back_image' => ['nullable', 'image', 'max:10240'],
            'auto_add_to_set' => ['nullable', 'boolean'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'player_name.required_without' => 'Choose a player or type the player name on the card.',
        ];
    }
}
