<?php

namespace App\Http\Requests\Website;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreKeywordRankingRequest extends FormRequest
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
            'source' => ['required', 'string', 'max:255'],
            'rank' => ['nullable', 'integer', 'min:1'],
            'url_ranking' => ['nullable', 'string', 'max:2048', 'url'],
            'serp_features' => ['nullable', 'array'],
            'serp_features.*' => ['string', 'max:255'],
            'checked_at' => ['nullable', 'date', 'before_or_equal:now'],
        ];
    }
}
