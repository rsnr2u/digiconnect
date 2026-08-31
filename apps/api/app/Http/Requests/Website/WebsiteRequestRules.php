<?php

namespace App\Http\Requests\Website;

use App\Enums\WebsiteBusinessType;
use App\Enums\WebsiteCms;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Validation\Rule;

/**
 * One source of truth (CLAUDE.md) for the website field set (spec §7):
 * Store and Update both accept the full object (mirroring
 * UpdateOrganizationRequest's full-replace shape), so the validation
 * rules would otherwise be maintained identically in two places.
 */
class WebsiteRequestRules
{
    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public static function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            // Domain is derived from the URL's host (controller), not
            // taken as separate client input -- see docs/database.md for
            // why that isn't a second, driftable source of truth.
            'url' => ['required', 'string', 'max:2048', 'url:http,https'],

            'business_name' => ['nullable', 'string', 'max:255'],
            'industry' => ['nullable', 'string', 'max:255'],
            'business_description' => ['nullable', 'string', 'max:5000'],
            'business_type' => ['nullable', 'string', Rule::in(WebsiteBusinessType::values())],
            'cms' => ['nullable', 'string', Rule::in(WebsiteCms::values())],

            'target_countries' => ['nullable', 'array'],
            'target_countries.*' => ['string', 'size:2'],
            'target_cities' => ['nullable', 'array'],
            'target_cities.*' => ['string', 'max:255'],
            'target_languages' => ['nullable', 'array'],
            'target_languages.*' => ['string', 'max:10'],
            'target_audience' => ['nullable', 'string', 'max:2000'],
            'main_services' => ['nullable', 'array'],
            'main_services.*' => ['string', 'max:255'],
            'competitors' => ['nullable', 'array'],
            'competitors.*' => ['string', 'max:2048'],

            // spec §23 Local SEO fields (Phase 9) -- never invented, so
            // all remain optional; a null value stays null, never
            // defaulted to a fabricated placeholder.
            'address' => ['nullable', 'string', 'max:500'],
            'phone' => ['nullable', 'string', 'max:50'],
            'opening_hours' => ['nullable', 'array'],
            'opening_hours.*' => ['string', 'max:255'],
            'service_areas' => ['nullable', 'array'],
            'service_areas.*' => ['string', 'max:255'],

            'google_business_profile' => ['nullable', 'array'],
            'google_business_profile.name' => ['nullable', 'string', 'max:255'],
            'google_business_profile.place_id' => ['nullable', 'string', 'max:255'],
            'google_business_profile.url' => ['nullable', 'string', 'max:2048'],
        ];
    }
}
