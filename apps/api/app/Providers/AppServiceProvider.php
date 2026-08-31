<?php

namespace App\Providers;

use App\Contracts\DnsResolverContract;
use App\Contracts\PaymentGatewayInterface;
use App\Services\Billing\FeatureService;
use App\Services\Billing\StripePaymentGateway;
use App\Services\Dns\SystemDnsResolver;
use App\Services\WebsiteVerification\Verifiers\DnsTxtVerifier;
use App\Services\WebsiteVerification\Verifiers\HtmlFileVerifier;
use App\Services\WebsiteVerification\Verifiers\MetaTagVerifier;
use App\Services\WebsiteVerification\WebsiteVerificationService;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(DnsResolverContract::class, SystemDnsResolver::class);

        // spec §3/§39's payment abstraction (Phase 12) -- Stripe is the
        // only real implementation (Razorpay is the spec's own deferred
        // second option, see PaymentProvider's docblock), bound directly
        // since (unlike CMS connections) an organization never chooses
        // its own provider -- there's one gateway for the whole app.
        $this->app->bind(PaymentGatewayInterface::class, StripePaymentGateway::class);

        // Provider/service abstraction for website verification (spec
        // §8): each verifier is tagged so WebsiteVerificationService can
        // be handed all of them without this provider hardcoding a
        // switch statement -- adding a new method later means adding a
        // verifier class and one line here, not touching the service.
        $this->app->tag([MetaTagVerifier::class, DnsTxtVerifier::class, HtmlFileVerifier::class], 'website-verifiers');

        $this->app->bind(
            WebsiteVerificationService::class,
            fn (Application $app) => new WebsiteVerificationService($app->tagged('website-verifiers')),
        );
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        // Rate limit for the `throttle:api` middleware applied to every
        // /api/* route via bootstrap/app.php's statefulApi()/
        // throttleApi() (spec §35). Authenticated requests get their own
        // bucket per user, sized to their organization's real plan limit
        // (spec §38/§39, `FeatureService`'s `api_rate_limit` feature,
        // Phase 13 -- this replaces the flat 60/min every org used to
        // share); anonymous requests share the same 60/min baseline per
        // IP as before, since there's no organization to look a plan up
        // on.
        RateLimiter::for('api', function (Request $request) {
            $user = $request->user();

            if ($user === null) {
                return Limit::perMinute(60)->by($request->ip());
            }

            $organization = $user->currentOrganization;
            $limit = $organization !== null
                ? app(FeatureService::class)->limitFor($organization, 'api_rate_limit')
                : null;

            return Limit::perMinute($limit ?? 60)->by($user->id);
        });

        // This is an API-only app (no Blade "password.reset" view/route),
        // so the emailed reset link needs to point at the Next.js app
        // instead of Laravel's default web route.
        ResetPassword::createUrlUsing(function ($notifiable, string $token) {
            $frontendUrl = rtrim(config('app.frontend_url'), '/');
            $email = urlencode($notifiable->getEmailForPasswordReset());

            return "{$frontendUrl}/reset-password?token={$token}&email={$email}";
        });

        // Laravel's default VerifyEmail notification hardcodes the route
        // name 'verification.verify'; ours is namespaced
        // 'api.v1.auth.verification.verify' to match every other route in
        // this app (spec §33 versioning), so the URL builder needs
        // pointing at the real name explicitly.
        VerifyEmail::createUrlUsing(function ($notifiable) {
            return URL::temporarySignedRoute(
                'api.v1.auth.verification.verify',
                now()->addMinutes(config('auth.verification.expire', 60)),
                [
                    'id' => $notifiable->getKey(),
                    'hash' => sha1($notifiable->getEmailForVerification()),
                ]
            );
        });
    }
}
