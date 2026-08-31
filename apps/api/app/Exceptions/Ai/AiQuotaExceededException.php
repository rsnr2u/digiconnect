<?php

namespace App\Exceptions\Ai;

use RuntimeException;

/** The organization has used its full monthly AI credit allowance (spec §38). */
class AiQuotaExceededException extends RuntimeException {}
