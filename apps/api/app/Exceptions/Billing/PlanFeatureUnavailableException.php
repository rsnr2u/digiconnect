<?php

namespace App\Exceptions\Billing;

use RuntimeException;

/**
 * The organization's current plan doesn't include this feature at all
 * (e.g. AI content generation on Starter). Caught by the controller and
 * rendered as HTTP 402.
 */
class PlanFeatureUnavailableException extends RuntimeException {}
