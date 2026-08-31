<?php

namespace App\Exceptions\Billing;

use RuntimeException;

/**
 * A numeric plan limit (websites, team members, AI credits) would be
 * exceeded by the action being attempted. Caught by the controller and
 * rendered as HTTP 402, the same "payment required" semantics
 * `AiQuotaExceededException` already uses.
 */
class PlanLimitExceededException extends RuntimeException {}
