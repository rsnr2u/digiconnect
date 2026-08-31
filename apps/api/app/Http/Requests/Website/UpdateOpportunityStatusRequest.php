<?php

namespace App\Http\Requests\Website;

use App\Enums\OpportunityStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateOpportunityStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageOpportunities', $this->route('website')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'status' => ['required', 'string', Rule::in(OpportunityStatus::values())],
        ];
    }
}
