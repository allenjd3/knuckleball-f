<?php

namespace App\Http\Requests\Api\V1;

use Illuminate\Foundation\Http\FormRequest;

class ScanCardRequest extends FormRequest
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
            'image' => ['required', 'image', 'mimes:jpeg,jpg,png,heic,webp', 'max:10240'],
            'storage_location' => ['nullable', 'string', 'max:120'],
            'is_signed' => ['nullable', 'boolean'],
            'auto_add_to_set' => ['nullable', 'boolean'],
            'read_text' => ['nullable', 'array', 'max:200'],
            'read_text.*' => ['nullable', 'string', 'max:300'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'image.required' => 'Snap a photo of the card to scan it.',
            'image.max' => 'Card photos must be 10MB or smaller.',
        ];
    }
}
