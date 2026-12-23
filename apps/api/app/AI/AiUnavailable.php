<?php

namespace App\AI;

use RuntimeException;

/** AI is off, not configured, or unreachable. Rendered as 503; the rest of NADI is unaffected. */
final class AiUnavailable extends RuntimeException {}
