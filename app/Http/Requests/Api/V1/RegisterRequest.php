<?php

namespace App\Http\Requests\Api\V1;

use App\Actions\Fortify\PasswordValidationRules;
use App\Rules\SignupEmail;
use Illuminate\Foundation\Http\FormRequest;

class RegisterRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Same rules as the website's sign-up form (minus the browser-only
     * Cloudflare Turnstile check; the route is rate limited instead).
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', 'unique:users', new SignupEmail],
            'password' => $this->passwordRules(),
            'device_name' => ['required', 'string', 'max:255'],
            'website' => ['prohibited'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'That email already has a Knuckleball account. Try signing in instead.',
            'password.confirmed' => "Those passwords don't match.",
        ];
    }
}
