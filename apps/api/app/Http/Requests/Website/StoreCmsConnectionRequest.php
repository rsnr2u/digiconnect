<?php

namespace App\Http\Requests\Website;

use App\Enums\CmsProvider;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class StoreCmsConnectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageCms', $this->route('website')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'provider' => ['required', new Enum(CmsProvider::class)],
            'site_url' => ['required', 'url', 'max:2048'],
            'username' => ['required', 'string', 'max:255'],
            'application_password' => ['required', 'string', 'max:255'],
        ];
    }
}
