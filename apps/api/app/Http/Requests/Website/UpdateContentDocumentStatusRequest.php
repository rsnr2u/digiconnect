<?php

namespace App\Http\Requests\Website;

use App\Enums\ContentDocumentStatus;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateContentDocumentStatusRequest extends FormRequest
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
        $allowedValues = array_map(
            fn (ContentDocumentStatus $case) => $case->value,
            array_filter(ContentDocumentStatus::cases(), fn ($case) => ! in_array($case, [ContentDocumentStatus::Generating, ContentDocumentStatus::Failed], true)),
        );

        return [
            'status' => ['required', 'string', Rule::in($allowedValues)],
        ];
    }
}
