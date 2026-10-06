<?php

namespace App\Services\Payments;

use App\Settings\OperationsSettings;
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

    /**
     * Whether an enabled gateway for the currency is paused (checkout shows "try again soon").
     */
    public function pausedFor(string $currency): bool
    {
        $operations = $this->container->make(OperationsSettings::class);

        foreach ($this->enabled() as $key => $gateway) {
            if ($operations->isPaused($key) && in_array($currency, $gateway['currencies'], true)) {
                return true;
            }
        }

        return false;
    }

    public function has(string $key): bool
    {
        return (bool) config("payments.gateways.{$key}.enabled", false);
    }

    /**
     * Gateways switched on in .env, for the kill switches in Settings → Operations.
     *
     * @return array<string, array{label: string, currencies: list<string>}>
     */
    public function enabled(): array
    {
        /** @var array<string, array<string, mixed>> $gateways */
        $gateways = config('payments.gateways', []);

        return collect($gateways)
            ->filter(fn (array $config) => (bool) ($config['enabled'] ?? false))
            ->map(fn (array $config, string $key) => [
                'label' => (string) ($config['label'] ?? $key),
                'currencies' => array_values(array_map('strval', (array) ($config['currencies'] ?? []))),
            ])
            ->all();
    }

    /**
     * Enabled gateways that accept the currency, for the checkout choice. Gateways
     * paused by staff (Settings → Operations) are left out; get() still resolves
     * them so started payments are verified.
     *
     * @return list<array{key: string, label: string}>
     */
    public function availableFor(string $currency): array
    {
        /** @var array<string, array<string, mixed>> $gateways */
        $gateways = config('payments.gateways', []);
        $operations = $this->container->make(OperationsSettings::class);
        $available = [];

        foreach ($gateways as $key => $config) {
            if (($config['enabled'] ?? false) && ! $operations->isPaused($key) && in_array($currency, (array) ($config['currencies'] ?? []), true)) {
                $available[] = ['key' => $key, 'label' => __((string) ($config['label'] ?? $key))];
            }
        }

        return $available;
    }
}
