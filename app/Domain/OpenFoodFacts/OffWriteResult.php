<?php

namespace App\Domain\OpenFoodFacts;

/**
 * The outcome of a write to Open Food Facts, with a message for the administrator when there is
 * something to read (a refusal, or fields the server ignored). Never contains the password.
 */
final class OffWriteResult
{
    public function __construct(
        public readonly WriteOutcome $outcome,
        public readonly ?string $message = null,
    ) {}
}
