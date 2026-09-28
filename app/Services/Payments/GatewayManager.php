<?php

namespace App\Services\Payments;

use Illuminate\Contracts\Container\Container;
use InvalidArgumentException;

/**
 * Resolves gateway drivers from config/payments.php.
 */
class GatewayManager
{
    /** @var array<string, PaymentGateway> */
    private array $resolved = [];

    public function __construct(private readonly Container $container)
    {
        //
    }

    public function get(string $key): PaymentGateway
    {
        if (isset($this->resolved[$key])) {
            return $this->resolved[$key];
        }

        /** @var array<string, mixed>|null $config */
        $config = config("payments.gateways.{$key}");

        if (! is_array($config) || ! ($config['enabled'] ?? false)) {
            throw new InvalidArgumentException("Payment gateway [{$key}] is not available.");
        }

        /** @var PaymentGateway $gateway */
        $gateway = $this->container->make((string) $config['driver'], ['key' => $key, 'config' => $config]);

        return $this->resolved[$key] = $gateway;
    }

    public function has(string $key): bool
    {
        return (bool) config("payments.gateways.{$key}.enabled", false);
    }

    /**
     * Enabled gateways that accept the currency, for the checkout choice.
     *
     * @return list<array{key: string, label: string}>
     */
    public function availableFor(string $currency): array
    {
        /** @var array<string, array<string, mixed>> $gateways */
        $gateways = config('payments.gateways', []);
        $available = [];

        foreach ($gateways as $key => $config) {
            if (($config['enabled'] ?? false) && in_array($currency, (array) ($config['currencies'] ?? []), true)) {
                $available[] = ['key' => $key, 'label' => __((string) ($config['label'] ?? $key))];
            }
        }

        return $available;
    }
}
