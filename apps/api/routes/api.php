<?php

use App\Http\Controllers\Api\V1\AiUsageController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Api\V1\Auth\CurrentUserController;
use App\Http\Controllers\Api\V1\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Api\V1\Auth\NewPasswordController;
use App\Http\Controllers\Api\V1\Auth\PasswordController;
use App\Http\Controllers\Api\V1\Auth\PasswordResetLinkController;
use App\Http\Controllers\Api\V1\Auth\ProfileController;
use App\Http\Controllers\Api\V1\Auth\RegisterController;
use App\Http\Controllers\Api\V1\Auth\VerifyEmailController;
use App\Http\Controllers\Api\V1\CmsConnectionController;
use App\Http\Controllers\Api\V1\CmsPublicationController;
use App\Http\Controllers\Api\V1\CompetitorController;
use App\Http\Controllers\Api\V1\ContentBriefController;
use App\Http\Controllers\Api\V1\ContentDocumentController;
use App\Http\Controllers\Api\V1\CrawledPageController;
use App\Http\Controllers\Api\V1\GeoMetricsController;
use App\Http\Controllers\Api\V1\GeoQueryController;
use App\Http\Controllers\Api\V1\GeoRunController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\InternalLinkOpportunityController;
use App\Http\Controllers\Api\V1\InvitationAcceptController;
use App\Http\Controllers\Api\V1\KeywordController;
use App\Http\Controllers\Api\V1\KeywordRankingController;
use App\Http\Controllers\Api\V1\OpportunityController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\OrganizationInvitationController;
use App\Http\Controllers\Api\V1\OrganizationMemberController;
use App\Http\Controllers\Api\V1\PlanController;
use App\Http\Controllers\Api\V1\ReportingController;
use App\Http\Controllers\Api\V1\SeoFindingController;
use App\Http\Controllers\Api\V1\StripeWebhookController;
use App\Http\Controllers\Api\V1\SubscriptionController;
use App\Http\Controllers\Api\V1\TaskController;
use App\Http\Controllers\Api\V1\WebsiteAnalysisController;
use App\Http\Controllers\Api\V1\WebsiteController;
use App\Http\Controllers\Api\V1\WebsiteCrawlController;
use App\Http\Controllers\Api\V1\WebsiteVerificationController;
use Illuminate\Support\Facades\Route;

// API versioning per spec §33: every route lives under /api/v1/... so a
// future breaking change can be introduced as /api/v2/... alongside it
// instead of mutating routes existing clients depend on.
Route::prefix('v1')->name('api.v1.')->group(function (): void {
    Route::get('/health', HealthController::class)->name('health');

    // spec §35 "signed webhooks" -- public (Stripe calls this directly,
    // no session), authenticated by its own signature check instead
    // (PaymentGatewayInterface::verifyWebhook). Same "public, self-
    // authenticating" shape as /health, not the auth:sanctum group.
    Route::post('/webhooks/stripe', [StripeWebhookController::class, 'handle'])->name('webhooks.stripe');

    Route::prefix('auth')->name('auth.')->group(function (): void {
        // Public.
        Route::post('/register', [RegisterController::class, 'store'])->name('register');
        Route::post('/login', [AuthenticatedSessionController::class, 'store'])->name('login');
        Route::post('/forgot-password', [PasswordResetLinkController::class, 'store'])->name('password.email');
        Route::post('/reset-password', [NewPasswordController::class, 'store'])->name('password.store');

        // Reached by clicking the emailed link -- signed URL is the
        // access control, not the session, but the request still needs
        // to identify who's verifying (spec: EmailVerificationRequest
        // checks the route's {id} against the authenticated user).
        Route::get('/email/verify/{id}/{hash}', VerifyEmailController::class)
            ->middleware(['auth:sanctum', 'signed', 'throttle:6,1'])
            ->name('verification.verify');

        // Authenticated.
        Route::middleware('auth:sanctum')->group(function (): void {
            Route::post('/logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
            Route::post('/logout-other-sessions', [AuthenticatedSessionController::class, 'destroyOthers'])->name('logout-other-sessions');
            Route::get('/user', [CurrentUserController::class, 'show'])->name('user');
            Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
            Route::put('/password', [PasswordController::class, 'update'])->name('password.update');
            Route::post('/email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
                ->middleware('throttle:6,1')
                ->name('verification.send');
        });
    });

    Route::middleware('auth:sanctum')->group(function (): void {
        Route::apiResource('organizations', OrganizationController::class);
        Route::post('/organizations/{organization}/switch', [OrganizationController::class, 'switch'])->name('organizations.switch');
        Route::post('/organizations/{organization}/leave', [OrganizationMemberController::class, 'leave'])->name('organizations.leave');

        Route::get('/organizations/{organization}/members', [OrganizationMemberController::class, 'index'])->name('organizations.members.index');
        Route::put('/organizations/{organization}/members/{member}', [OrganizationMemberController::class, 'update'])->name('organizations.members.update');
        Route::delete('/organizations/{organization}/members/{member}', [OrganizationMemberController::class, 'destroy'])->name('organizations.members.destroy');

        Route::get('/organizations/{organization}/invitations', [OrganizationInvitationController::class, 'index'])->name('organizations.invitations.index');
        Route::post('/organizations/{organization}/invitations', [OrganizationInvitationController::class, 'store'])->name('organizations.invitations.store');
        Route::delete('/organizations/{organization}/invitations/{invitation}', [OrganizationInvitationController::class, 'destroy'])->name('organizations.invitations.destroy');

        Route::post('/invitations/{token}/accept', InvitationAcceptController::class)->name('invitations.accept');

        // CLAUDE.md "audit trail on every write" (spec §35).
        Route::get('/organizations/{organization}/audit-logs', [AuditLogController::class, 'index'])->name('organizations.audit-logs.index');

        // spec §39 "Billing Architecture". Plans are viewable to any
        // authenticated user (a pricing/upgrade comparison, not
        // organization-scoped); the subscription itself is.
        Route::get('/plans', [PlanController::class, 'index'])->name('plans.index');
        Route::get('/organizations/{organization}/subscription', [SubscriptionController::class, 'show'])->name('organizations.subscription.show');
        Route::post('/organizations/{organization}/subscription/checkout', [SubscriptionController::class, 'checkout'])
            ->middleware('throttle:10,1')
            ->name('organizations.subscription.checkout');
        Route::post('/organizations/{organization}/subscription/cancel', [SubscriptionController::class, 'cancel'])->name('organizations.subscription.cancel');

        // Scoped to the caller's active workspace (current_organization_id),
        // not a URL-nested organization ID -- spec §33's example routes
        // are flat, see docs/architecture.md.
        Route::apiResource('websites', WebsiteController::class);

        Route::get('/websites/{website}/verification', [WebsiteVerificationController::class, 'show'])->name('websites.verification.show');
        Route::post('/websites/{website}/verification', [WebsiteVerificationController::class, 'store'])->name('websites.verification.store');
        // A verifier makes a real outbound DNS/HTTP call (spec §35 rate
        // limiting) -- capped well below the baseline API limit so
        // repeated "check now" clicks can't be used to hammer a target.
        Route::post('/websites/{website}/verification/check', [WebsiteVerificationController::class, 'check'])
            ->middleware('throttle:12,1')
            ->name('websites.verification.check');

        // Phase 4: crawler (spec §9). Starting a crawl dispatches
        // CrawlWebsiteJob onto the dedicated `crawl` Horizon queue
        // (config/horizon.php) -- throttled independently of verification
        // since a crawl is a much heavier operation (many outbound
        // requests over potentially minutes, not one check).
        Route::post('/websites/{website}/crawl', [WebsiteCrawlController::class, 'store'])
            ->middleware('throttle:6,1')
            ->name('websites.crawl.store');
        Route::get('/websites/{website}/crawl', [WebsiteCrawlController::class, 'show'])->name('websites.crawl.show');

        Route::get('/websites/{website}/pages', [CrawledPageController::class, 'index'])->name('websites.pages.index');
        Route::get('/websites/{website}/pages/{crawledPage}', [CrawledPageController::class, 'show'])->name('websites.pages.show');

        // Phase 5: SEO analysis engine (spec §10/§11). A successful crawl
        // already chains into AnalyzeWebsiteJob automatically -- this
        // POST is for a manual re-run (e.g. after a scoring-rule change).
        Route::post('/websites/{website}/analyze', [WebsiteAnalysisController::class, 'store'])
            ->middleware('throttle:6,1')
            ->name('websites.analyze.store');
        Route::get('/websites/{website}/analysis', [WebsiteAnalysisController::class, 'show'])->name('websites.analysis.show');
        Route::get('/websites/{website}/findings', [SeoFindingController::class, 'index'])->name('websites.findings.index');

        // Phase 6: opportunity engine (spec §12). Discovery is chained
        // automatically after analysis (DiscoverOpportunitiesJob) -- there
        // is no manual "discover" trigger, only listing and status updates.
        Route::get('/websites/{website}/opportunities', [OpportunityController::class, 'index'])->name('websites.opportunities.index');
        Route::patch('/websites/{website}/opportunities/{opportunity}', [OpportunityController::class, 'update'])->name('websites.opportunities.update');
        Route::post('/websites/{website}/opportunities/{opportunity}/convert-to-task', [OpportunityController::class, 'convertToTask'])->name('websites.opportunities.convert-to-task');

        // spec §30 "Task / Action System".
        Route::get('/websites/{website}/tasks', [TaskController::class, 'index'])->name('websites.tasks.index');
        Route::patch('/websites/{website}/tasks/{task}/status', [TaskController::class, 'updateStatus'])->name('websites.tasks.status');

        // Phase 7: AI content engine (spec §15/§16/§17) + internal
        // linking engine (spec §18). Brief/draft generation each make a
        // real AI call and are throttled tighter than the read routes
        // for the same cost-control reasoning as crawl/analyze
        // (spec §38) -- AiUsageService's org-level credit quota is the
        // real gate, this throttle just stops rapid-fire double-clicks.
        Route::post('/websites/{website}/content-briefs', [ContentBriefController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('websites.content-briefs.store');
        Route::get('/websites/{website}/content-briefs', [ContentBriefController::class, 'index'])->name('websites.content-briefs.index');
        Route::get('/websites/{website}/content-briefs/{contentBrief}', [ContentBriefController::class, 'show'])->name('websites.content-briefs.show');

        Route::post('/websites/{website}/content-documents', [ContentDocumentController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('websites.content-documents.store');
        Route::get('/websites/{website}/content-documents', [ContentDocumentController::class, 'index'])->name('websites.content-documents.index');
        Route::get('/websites/{website}/content-documents/{contentDocument}', [ContentDocumentController::class, 'show'])->name('websites.content-documents.show');
        Route::put('/websites/{website}/content-documents/{contentDocument}', [ContentDocumentController::class, 'update'])->name('websites.content-documents.update');
        Route::patch('/websites/{website}/content-documents/{contentDocument}/status', [ContentDocumentController::class, 'updateStatus'])->name('websites.content-documents.status');

        // Discovery is chained automatically after analysis
        // (DiscoverInternalLinksJob) -- same "no manual trigger, only
        // listing and status updates" shape as opportunities.
        Route::get('/websites/{website}/internal-links', [InternalLinkOpportunityController::class, 'index'])->name('websites.internal-links.index');
        Route::patch('/websites/{website}/internal-links/{internalLink}', [InternalLinkOpportunityController::class, 'update'])->name('websites.internal-links.update');

        Route::get('/organizations/{organization}/ai-usage', [AiUsageController::class, 'show'])->name('organizations.ai-usage.show');

        // Phase 8: Keyword Module (spec §19). Rankings are manual entry
        // only -- see docs/keyword-competitor-engine.md.
        Route::get('/websites/{website}/keywords', [KeywordController::class, 'index'])->name('websites.keywords.index');
        Route::post('/websites/{website}/keywords', [KeywordController::class, 'store'])->name('websites.keywords.store');
        Route::get('/websites/{website}/keywords/{keyword}', [KeywordController::class, 'show'])->name('websites.keywords.show');
        Route::put('/websites/{website}/keywords/{keyword}', [KeywordController::class, 'update'])->name('websites.keywords.update');
        Route::delete('/websites/{website}/keywords/{keyword}', [KeywordController::class, 'destroy'])->name('websites.keywords.destroy');
        Route::get('/websites/{website}/keywords/{keyword}/rankings', [KeywordRankingController::class, 'index'])->name('websites.keywords.rankings.index');
        Route::post('/websites/{website}/keywords/{keyword}/rankings', [KeywordRankingController::class, 'store'])->name('websites.keywords.rankings.store');

        // Phase 8: Competitor Module (spec §20). Manual entry only --
        // "Later support discovery" (spec's own wording).
        Route::get('/websites/{website}/competitors', [CompetitorController::class, 'index'])->name('websites.competitors.index');
        Route::post('/websites/{website}/competitors', [CompetitorController::class, 'store'])->name('websites.competitors.store');
        Route::get('/websites/{website}/competitors/{competitor}', [CompetitorController::class, 'show'])->name('websites.competitors.show');
        Route::delete('/websites/{website}/competitors/{competitor}', [CompetitorController::class, 'destroy'])->name('websites.competitors.destroy');
        Route::get('/websites/{website}/competitors/{competitor}/pages', [CompetitorController::class, 'pages'])->name('websites.competitors.pages');
        // Crawls a third-party site -- throttled well below the tenant's
        // own crawl/analyze limit (spec §35).
        Route::post('/websites/{website}/competitors/{competitor}/analyze', [CompetitorController::class, 'analyze'])
            ->middleware('throttle:6,1')
            ->name('websites.competitors.analyze');

        // Phase 9: GEO module (spec §21). Manual query entry, like
        // keywords/competitors -- "run" is a separate endpoint from CRUD
        // since it's a real, cost-controlled AI call (spec §38), same
        // "CRUD vs. trigger" split as keyword rankings and competitor
        // analysis. AEO (spec §22) has no endpoints of its own -- it
        // surfaces through the existing /findings, /analysis, and
        // /opportunities endpoints (see docs/geo-aeo-engine.md).
        Route::get('/websites/{website}/geo', [GeoMetricsController::class, 'show'])->name('websites.geo.show');
        Route::get('/websites/{website}/geo/queries', [GeoQueryController::class, 'index'])->name('websites.geo.queries.index');
        Route::post('/websites/{website}/geo/queries', [GeoQueryController::class, 'store'])->name('websites.geo.queries.store');
        Route::delete('/websites/{website}/geo/queries/{geoQuery}', [GeoQueryController::class, 'destroy'])->name('websites.geo.queries.destroy');
        Route::get('/websites/{website}/geo/queries/{geoQuery}/runs', [GeoQueryController::class, 'runs'])->name('websites.geo.queries.runs');
        // Runs every active monitored query -- N real AI calls, throttled
        // well below the baseline limit like every other AI-call endpoint.
        Route::post('/websites/{website}/geo/run', [GeoRunController::class, 'store'])
            ->middleware('throttle:6,1')
            ->name('websites.geo.run');

        // Phase 10: CMS integrations (spec §25). One connection per
        // (website, provider) -- `store` connects/reconnects, `test`
        // actually calls the CMS rather than trusting saved credentials
        // (CLAUDE.md "never claim an integration works without actually
        // testing it").
        Route::get('/websites/{website}/cms-connections', [CmsConnectionController::class, 'index'])->name('websites.cms-connections.index');
        Route::post('/websites/{website}/cms-connections', [CmsConnectionController::class, 'store'])->name('websites.cms-connections.store');
        Route::put('/websites/{website}/cms-connections/{cmsConnection}', [CmsConnectionController::class, 'update'])->name('websites.cms-connections.update');
        Route::delete('/websites/{website}/cms-connections/{cmsConnection}', [CmsConnectionController::class, 'destroy'])->name('websites.cms-connections.destroy');
        Route::post('/websites/{website}/cms-connections/{cmsConnection}/test', [CmsConnectionController::class, 'test'])
            ->middleware('throttle:10,1')
            ->name('websites.cms-connections.test');

        // Pushing/publishing a document makes a real outbound call to
        // the customer's live CMS -- throttled like every other
        // outbound-call endpoint (spec §35).
        Route::get('/websites/{website}/content-documents/{contentDocument}/cms-publications', [CmsPublicationController::class, 'index'])
            ->name('websites.content-documents.cms-publications.index');
        Route::post('/websites/{website}/content-documents/{contentDocument}/cms-publications', [CmsPublicationController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('websites.content-documents.cms-publications.store');

        // Phase 11: Reporting (spec §26). Read-only aggregations over
        // data every earlier phase already computed -- see
        // ReportingService's docblock.
        Route::get('/websites/{website}/reports/overview', [ReportingController::class, 'overview'])->name('websites.reports.overview');
        Route::get('/websites/{website}/reports/seo', [ReportingController::class, 'seo'])->name('websites.reports.seo');
        Route::get('/websites/{website}/reports/ai-visibility', [ReportingController::class, 'aiVisibility'])->name('websites.reports.ai-visibility');
    });

    // Reports, analytics, ... are added phase by phase (spec §40) --
    // Phase 9 adds the GEO/AEO/Local SEO modules on top of Phase 8's
    // keyword and competitor engines.
});
