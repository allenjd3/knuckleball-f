<?php

namespace App\Http\Requests\Api\V1;

use App\Enums\OfferType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class MakeOfferRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()->can('view', $this->route('conversation'));
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::enum(OfferType::class)],
            'amount' => ['nullable', 'required_if:type,cash', 'numeric', 'min:0.01', 'max:999999.99'],
            'trade_note' => ['nullable', 'required_if:type,trade', 'string', 'max:500'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'amount.required_if' => 'Enter the amount you want to offer.',
            'trade_note.required_if' => 'Describe what you would trade.',
        ];
    }
}
