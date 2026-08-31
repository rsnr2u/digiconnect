<?php

namespace App\Providers;

use Illuminate\Support\Facades\Gate;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\HorizonApplicationServiceProvider;

class HorizonServiceProvider extends HorizonApplicationServiceProvider
{
    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        parent::boot();

        // Horizon::routeSmsNotificationsTo('15556667777');
        // Horizon::routeMailNotificationsTo('example@example.com');
        // Horizon::routeSlackNotificationsTo('slack-webhook-url', '#channel');
    }

    /**
     * Register the Horizon gate (spec §35 -- Horizon exposes queue
     * internals, not customer data, but still shouldn't be open to every
     * organization member). This app has no platform-superadmin role
     * concept (only per-organization member roles), so real access
     * control here is a real, env-configured allowlist of operator
     * emails -- `HORIZON_ADMIN_EMAILS`, comma-separated -- rather than a
     * fabricated admin-role system this app doesn't otherwise have. An
     * empty (default) list denies everyone in non-local environments,
     * same fail-closed behavior as the stubbed `[]` this replaces; it
     * simply becomes configurable without editing code once real
     * operators exist.
     */
    protected function gate(): void
    {
        Gate::define('viewHorizon', function ($user = null) {
            $admins = array_filter(array_map('trim', explode(',', (string) config('horizon.admin_emails', ''))));

            return in_array(optional($user)->email, $admins, true);
        });
    }
}
