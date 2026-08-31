<?php

namespace App\Http\Requests\Website;

use App\Enums\OrganizationRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;

class StoreWebsiteRequest extends FormRequest
{
    public function authorize(): bool
    {
        $organization = $this->user()?->currentOrganization;

        if ($organization === null) {
            return false;
        }

        // Website creation needs an active organization for context (spec
        // §33's flat /websites routes are implicitly scoped to it, see
        // docs/architecture.md), so this can't be a bare Website::class
        // check the way StoreOrganizationRequest's create check is.
        return $this->user()->hasAtLeastRoleIn($organization, OrganizationRole::Manager);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return WebsiteRequestRules::rules();
    }
}
