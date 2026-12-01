<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class StartConversationRequest extends FormRequest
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
            'user_card_id' => ['required_without:user_id', 'nullable', 'integer', 'exists:user_cards,id'],
            'user_id' => ['required_without:user_card_id', 'nullable', 'integer', 'exists:users,id'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'user_card_id.required_without' => 'Choose a listed card or a member to message.',
        ];
    }
}
