<?php

namespace App\Domain\OpenFoodFacts;

use RuntimeException;

/**
 * Open Food Facts could not be asked right now: no connection, a timeout, a rate limit
 * (429) or a server error (5xx).
 */
class OpenFoodFactsUnavailable extends RuntimeException {}
