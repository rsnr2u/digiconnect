<?php

namespace App\Http\Requests\Website;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreGeoQueryRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageGeo', $this->route('website')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'query' => ['required', 'string', 'max:2000'],
            'topic' => ['nullable', 'string', 'max:255'],
        ];
    }
}
