<?php

namespace App\Http\Requests\Website;

use Illuminate\Foundation\Http\FormRequest;

class StoreWebsiteAnalysisRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('analyze', $this->route('website')) ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
