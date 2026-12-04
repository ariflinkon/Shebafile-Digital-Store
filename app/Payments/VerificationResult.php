<?php

namespace App\Payments;

final class VerificationResult
{
    public const SUCCESS = 'success';

    public const FAILED = 'failed';

    public const CANCELLED = 'cancelled';

    public const PENDING = 'pending';

    public function __construct(
        public readonly string $status,
        public readonly ?float $paidAmount = null,
        public readonly ?string $method = null,
        public readonly ?string $gatewayTransactionId = null,
        public readonly ?string $error = null,
        public readonly array $raw = [],
    ) {}

    public function isSuccess(): bool
    {
        return $this->status === self::SUCCESS;
    }
}
