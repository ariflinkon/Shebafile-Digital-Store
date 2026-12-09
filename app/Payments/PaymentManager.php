<?php

namespace App\Payments;

use App\Payments\Gateways\EpsGateway;
use App\Payments\Gateways\TestGateway;
use InvalidArgumentException;

class PaymentManager
{
    /** @var array<string, class-string<PaymentGateway>> */
    protected array $gateways = [
        'eps' => EpsGateway::class,
        'test' => TestGateway::class,
    ];

    public function gateway(string $name): PaymentGateway
    {
        $class = $this->gateways[$name] ?? throw new InvalidArgumentException("Unknown payment gateway [{$name}].");

        return app($class);
    }

    /** @return array<string, PaymentGateway> gateways customers can pay with right now */
    public function available(): array
    {
        return collect(array_keys($this->gateways))
            ->mapWithKeys(fn (string $name) => [$name => $this->gateway($name)])
            ->filter(fn (PaymentGateway $g) => $g->isAvailable())
            ->all();
    }

    public function default(): ?PaymentGateway
    {
        $available = $this->available();

        return $available[setting('payments.gateway', 'eps')] ?? (reset($available) ?: null);
    }
}
