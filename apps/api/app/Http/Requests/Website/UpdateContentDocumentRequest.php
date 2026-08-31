<?php

namespace App\Http\Requests\Website;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

/**
 * A human edit of the content editor (spec §17) -- title/slug/meta/body.
 * Saving here always adds a new content_versions row (see
 * ContentDocumentController::update); it never touches `status` (use
 * UpdateContentDocumentStatusRequest for that).
 */
class UpdateContentDocumentRequest extends FormRequest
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
            'title' => ['sometimes', 'string', 'max:255'],
            'slug' => ['sometimes', 'string', 'max:255', 'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/'],
            'meta_title' => ['sometimes', 'nullable', 'string', 'max:255'],
            'meta_description' => ['sometimes', 'nullable', 'string', 'max:500'],
            'body' => ['sometimes', 'string'],
            'featured_image_url' => ['sometimes', 'nullable', 'url', 'max:2048'],
        ];
    }
}
