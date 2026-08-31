<?php

namespace App\Http\Requests\Website;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreContentBriefRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageContent', $this->route('website')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'primary_keyword' => ['required', 'string', 'max:255'],
            'secondary_keywords' => ['sometimes', 'array', 'max:10'],
            'secondary_keywords.*' => ['string', 'max:255'],
            'additional_instructions' => ['nullable', 'string', 'max:2000'],
            'content_project_id' => ['nullable', 'uuid', 'exists:content_projects,id'],
        ];
    }
}
