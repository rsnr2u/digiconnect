<?php

namespace App\Http\Requests\Website;

use App\Enums\CmsPublicationAction;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreCmsPublicationRequest extends FormRequest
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
            'cms_connection_id' => ['required', 'uuid'],
            'action' => ['required', new Enum(CmsPublicationAction::class)],
        ];
    }
}
