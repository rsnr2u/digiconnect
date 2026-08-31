<?php

namespace App\Http\Requests\Website;

use App\Enums\InternalLinkStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateInternalLinkStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageInternalLinks', $this->route('website')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(InternalLinkStatus::values())],
        ];
    }
}
