<?php

namespace App\Domain\OpenFoodFacts;

/**
 * How a write to Open Food Facts ended: stored, to be tried again later, or refused for good.
 */
enum WriteOutcome
{
    case Saved;
    case Temporary;
    case Rejected;
}
