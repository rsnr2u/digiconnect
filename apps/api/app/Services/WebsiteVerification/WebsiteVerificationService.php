<?php

namespace App\Services\WebsiteVerification;

use App\Contracts\WebsiteVerifierContract;
use App\Enums\VerificationMethod;
use App\Enums\VerificationStatus;
use App\Enums\WebsiteStatus;
use App\Exceptions\VerificationCheckFailedException;
use App\Models\User;
use App\Models\Website;
use App\Models\WebsiteVerification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use RuntimeException;

/**
 * Provider/service abstraction for website ownership verification (spec
 * §8). Resolves the right App\Contracts\WebsiteVerifierContract for a
 * verification's method and drives the pending -> verified/failed
 * lifecycle; the verifiers themselves only know how to check one method.
 */
class WebsiteVerificationService
{
    /** @var array<string, WebsiteVerifierContract> */
    private readonly array $verifiers;

    /**
     * @param  iterable<WebsiteVerifierContract>  $verifiers
     */
    public function __construct(iterable $verifiers)
    {
        $indexed = [];
        foreach ($verifiers as $verifier) {
            $indexed[$verifier->method()->value] = $verifier;
        }

        $this->verifiers = $indexed;
    }

    /**
     * Selects (or re-selects) a verification method, issuing a fresh
     * token. A website only ever has one active verification record --
     * switching methods replaces it rather than accumulating history.
     */
    public function start(Website $website, User $user, VerificationMethod $method): WebsiteVerification
    {
        return DB::transaction(function () use ($website, $user, $method) {
            $verification = $website->verification()->first();

            $attributes = [
                'method' => $method,
                'token' => Str::random(32),
                'status' => VerificationStatus::Pending,
                'attempts' => 0,
                'last_checked_at' => null,
                'verified_at' => null,
                'last_error' => null,
            ];

            if ($verification === null) {
                $verification = WebsiteVerification::create([
                    'website_id' => $website->id,
                    'created_by' => $user->id,
                    ...$attributes,
                ]);
            } else {
                $verification->forceFill($attributes)->save();
            }

            if ($website->status === WebsiteStatus::Created) {
                $website->forceFill(['status' => WebsiteStatus::VerificationPending])->save();
            }

            return $verification;
        });
    }

    /**
     * @return array<string, mixed>
     */
    public function instructions(Website $website, WebsiteVerification $verification): array
    {
        return $this->verifierFor($verification->method)->instructions($website, $verification);
    }

    /**
     * Runs the check right now. Never throws for an ordinary "not found
     * yet" result -- only for a programming error (no verifier for the
     * stored method, which validation should have already prevented).
     */
    public function check(Website $website, WebsiteVerification $verification): WebsiteVerification
    {
        $verifier = $this->verifierFor($verification->method);

        $verification->forceFill([
            'attempts' => $verification->attempts + 1,
            'last_checked_at' => now(),
        ]);

        try {
            $found = $verifier->verify($website, $verification);
        } catch (VerificationCheckFailedException $e) {
            $verification->forceFill([
                'status' => VerificationStatus::Failed,
                'last_error' => $e->getMessage(),
            ])->save();

            return $verification;
        }

        if ($found) {
            $verification->forceFill([
                'status' => VerificationStatus::Verified,
                'verified_at' => now(),
                'last_error' => null,
            ])->save();

            $website->forceFill(['status' => WebsiteStatus::Verified])->save();
        } else {
            $verification->forceFill([
                'status' => VerificationStatus::Failed,
                'last_error' => "The {$verification->method->label()} check did not find the expected token. Double-check it's in place, then try again.",
            ])->save();
        }

        return $verification;
    }

    private function verifierFor(VerificationMethod $method): WebsiteVerifierContract
    {
        return $this->verifiers[$method->value]
            ?? throw new RuntimeException("No verifier registered for method \"{$method->value}\".");
    }
}
