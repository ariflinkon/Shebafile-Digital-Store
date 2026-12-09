<?php

namespace App\Payments;

final class InitiationResult
{
    public function __construct(
        public readonly ?string $redirectUrl,
        public readonly ?string $gatewayTransactionId = null,
        public readonly ?string $error = null,
        public readonly array $raw = [],
    ) {}

    public function ok(): bool
    {
        return $this->redirectUrl !== null && $this->error === null;
    }
}
