<?php

namespace App\Http\Requests\Api\V1;

use App\Models\InformationRequest;
use Illuminate\Foundation\Http\FormRequest;

class StorePlayerRequestRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('create', InformationRequest::class);
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'player_name' => ['required', 'string', 'max:120'],
            'category_id' => ['required', 'integer', 'exists:categories,id'],
            'team_name' => ['nullable', 'string', 'max:120'],
            'note' => ['nullable', 'string', 'max:280'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'player_name.required' => 'Enter the player\'s name.',
            'category_id.required' => 'Choose a category.',
        ];
    }
}
