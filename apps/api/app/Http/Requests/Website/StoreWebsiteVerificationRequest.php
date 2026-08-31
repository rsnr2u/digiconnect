<?php

namespace App\Http\Requests\Website;

use App\Enums\VerificationMethod;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreWebsiteVerificationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageVerification', $this->route('website')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'method' => ['required', 'string', Rule::in(VerificationMethod::values())],
        ];
    }
}
