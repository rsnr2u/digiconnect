<?php

namespace App\Http\Requests\Billing;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Only `plan_slug` comes from the client -- success/cancel URLs are
 * built server-side from `config('app.frontend_url')`
 * (`SubscriptionController::checkout`), never accepted from the request,
 * to avoid an open-redirect through Stripe's own checkout flow.
 */
class StoreCheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manageBilling', $this->route('organization')) ?? false;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'plan_slug' => ['required', 'string', Rule::exists('plans', 'slug')->where('is_active', true)],
        ];
    }
}
