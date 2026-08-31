<?php

namespace App\Http\Requests\Website;

use App\Enums\KeywordGroup;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreKeywordRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageKeywords', $this->route('website')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'keyword' => ['required', 'string', 'max:255'],
            'group' => ['required', 'string', Rule::in(KeywordGroup::values())],
            'search_intent' => ['nullable', 'string', 'max:255'],
            'country' => ['nullable', 'string', 'size:2'],
            'language' => ['nullable', 'string', 'max:8'],
            'location' => ['nullable', 'string', 'max:255'],
            'target_url' => ['nullable', 'string', 'max:2048', 'url'],
            'volume' => ['nullable', 'integer', 'min:0'],
            'difficulty' => ['nullable', 'integer', 'min:0', 'max:100'],
            // spec §19: "Do not claim search volume or difficulty unless
            // supplied by a legitimate data provider" -- enforced here,
            // not just documented: a number without its source is refused.
            'data_source' => [
                Rule::requiredIf(fn () => $this->filled('volume') || $this->filled('difficulty')),
                'nullable', 'string', 'max:255',
            ],
            'notes' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'data_source.required_if' => 'A data source is required when setting a search volume or difficulty (spec §19: never claimed without a legitimate provider).',
        ];
    }
}
