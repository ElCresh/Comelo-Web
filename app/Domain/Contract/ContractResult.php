<?php

namespace App\Domain\Contract;

/**
 * Outcome of validating a value against a schema of the contract.
 */
final class ContractResult
{
    /**
     * @param  array<string, list<string>>  $errors  Messages keyed by dot path (e.g. "data.count").
     */
    public function __construct(
        public readonly bool $valid,
        public readonly array $errors = [],
    ) {}

    public static function valid(): self
    {
        return new self(true);
    }

    /**
     * @param  array<string, list<string>>  $errors
     */
    public static function invalid(array $errors): self
    {
        return new self(false, $errors);
    }
}
