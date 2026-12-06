<?php

namespace App\Domain\Sync;

/**
 * Result of applying the rule of an operation type: status, reason and packages affected.
 */
final class Outcome
{
    public const APPLIED = 'applied';

    public const REDUCED = 'reduced';

    public const REJECTED = 'rejected';

    public const DUPLICATE = 'duplicate';

    private function __construct(
        public readonly string $status,
        public readonly ?string $reason = null,
        public readonly ?int $appliedCount = null,
    ) {}

    public static function applied(?string $reason = null, ?int $appliedCount = null): self
    {
        return new self(self::APPLIED, $reason, $appliedCount);
    }

    public static function reduced(string $reason, int $appliedCount): self
    {
        return new self(self::REDUCED, $reason, $appliedCount);
    }

    public static function rejected(string $reason): self
    {
        return new self(self::REJECTED, $reason);
    }

    public static function duplicate(): self
    {
        return new self(self::DUPLICATE);
    }

    /**
     * The OperationResult of the contract.
     *
     * @return array{operation_id: string, status: string, reason?: string}
     */
    public function result(string $operationId): array
    {
        $result = ['operation_id' => $operationId, 'status' => $this->status];

        if ($this->reason !== null) {
            $result['reason'] = $this->reason;
        }

        return $result;
    }
}
