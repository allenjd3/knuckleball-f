<?php

namespace App\Http\Requests\Api\V1;

use App\Services\ExpoPushService;
use Closure;
use Illuminate\Foundation\Http\FormRequest;

class PushTokenRequest extends FormRequest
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
            'expo_push_token' => ['nullable', 'string', 'max:255', function (string $attribute, mixed $value, Closure $fail) {
                if ($value !== null && ! ExpoPushService::isExpoToken($value)) {
                    $fail('That is not a valid Expo push token.');
                }
            }],
        ];
    }
}
