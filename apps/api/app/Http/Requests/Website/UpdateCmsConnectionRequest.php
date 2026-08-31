<?php

namespace App\Http\Requests\Website;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A full credential replace, not a partial patch -- `site_url`/
 * `username`/`application_password` are one coherent credential set,
 * updating just one of them without the others invites saving a
 * mismatched combination.
 */
class UpdateCmsConnectionRequest extends FormRequest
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
            'site_url' => ['required', 'url', 'max:2048'],
            'username' => ['required', 'string', 'max:255'],
            'application_password' => ['required', 'string', 'max:255'],
        ];
    }
}
