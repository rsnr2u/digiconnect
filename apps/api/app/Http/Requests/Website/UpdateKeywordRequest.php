<?php

namespace App\Http\Requests\Website;

use App\Enums\KeywordGroup;
use App\Enums\KeywordStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateKeywordRequest extends FormRequest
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
            'keyword' => ['sometimes', 'string', 'max:255'],
            'group' => ['sometimes', 'string', Rule::in(KeywordGroup::values())],
            'search_intent' => ['sometimes', 'nullable', 'string', 'max:255'],
            'country' => ['sometimes', 'nullable', 'string', 'size:2'],
            'language' => ['sometimes', 'nullable', 'string', 'max:8'],
            'location' => ['sometimes', 'nullable', 'string', 'max:255'],
            'target_url' => ['sometimes', 'nullable', 'string', 'max:2048', 'url'],
            'volume' => ['sometimes', 'nullable', 'integer', 'min:0'],
            'difficulty' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:100'],
            'data_source' => [
                Rule::requiredIf(fn () => $this->filled('volume') || $this->filled('difficulty')),
                'nullable', 'string', 'max:255',
            ],
            'notes' => ['sometimes', 'nullable', 'string', 'max:2000'],
            'status' => ['sometimes', 'string', Rule::in(KeywordStatus::values())],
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
