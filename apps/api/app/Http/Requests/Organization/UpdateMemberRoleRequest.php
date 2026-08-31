<?php

namespace App\Http\Requests\Organization;

use App\Enums\OrganizationRole;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateMemberRoleRequest extends FormRequest
{
    /**
     * Coarse check only (actor is at least Admin) -- the fine-grained
     * "can THIS actor change THIS member to THIS specific role" check
     * (OrganizationPolicy::updateMemberRole) needs the validated role
     * enum, so it runs in the controller after rules() has validated it.
     */
    public function authorize(): bool
    {
        $organization = $this->route('organization');

        return $organization !== null
            && $this->user()?->hasAtLeastRoleIn($organization, OrganizationRole::Admin);
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'role' => ['required', 'string', Rule::in(OrganizationRole::values())],
        ];
    }
}
