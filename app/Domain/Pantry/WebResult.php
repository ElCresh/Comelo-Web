<?php

namespace App\Domain\Pantry;

/**
 * Outcome of the operations of one web action.
 *
 * Either the data did not match the contract (nothing was applied, errors per operation) or
 * the operations went through the sync and each has an OperationResult of the contract.
 */
final readonly class WebResult
{
    /**
     * @param  list<array{operation_id: string, status: string, reason?: string}>  $results  One per operation, in order.
     * @param  array<int, array<string, list<string>>>  $invalid  Contract errors by operation index, keyed by dot path (e.g. "data.count").
     */
    public function __construct(
        public array $results = [],
        public array $invalid = [],
    ) {}

    /**
     * @param  array<int, array<string, list<string>>>  $invalid
     */
    public static function invalid(array $invalid): self
    {
        return new self([], $invalid);
    }

    /**
     * Whether the data of every operation matched the contract (so they were sent to the sync).
     */
    public function valid(): bool
    {
        return $this->invalid === [];
    }

    /**
     * Whether every operation was applied.
     */
    public function ok(): bool
    {
        return $this->valid() && $this->firstProblem() === null;
    }

    /**
     * The first result that is not "applied" (reduced, rejected or duplicate), if any.
     *
     * @return array{operation_id: string, status: string, reason?: string}|null
     */
    public function firstProblem(): ?array
    {
        foreach ($this->results as $result) {
            if ($result['status'] !== 'applied') {
                return $result;
            }
        }

        return null;
    }

    /**
     * Contract errors of all operations, keyed by dot path of the operation (e.g. "data.count").
     *
     * @return array<string, list<string>>
     */
    public function errors(): array
    {
        $errors = [];

        foreach ($this->invalid as $operationErrors) {
            foreach ($operationErrors as $path => $messages) {
                $errors[$path] = array_values(array_unique([...($errors[$path] ?? []), ...$messages]));
            }
        }

        return $errors;
    }

    /**
     * Contract errors of the operation at the given index.
     *
     * @return array<string, list<string>>
     */
    public function errorsOf(int $index): array
    {
        return $this->invalid[$index] ?? [];
    }
}
