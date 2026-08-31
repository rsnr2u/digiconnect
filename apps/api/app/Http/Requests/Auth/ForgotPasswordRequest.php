<?php

namespace App\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class ForgotPasswordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        // Deliberately no `exists:users` rule: validating existence here
        // would let a caller enumerate registered emails from the error
        // response alone. The controller always returns the same generic
        // response regardless of whether the account exists.
        return [
            'email' => ['required', 'string', 'email'],
        ];
    }
}
