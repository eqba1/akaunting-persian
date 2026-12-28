<?php

namespace Modules\SmsNotifications\Drivers;

use Closure;
use InvalidArgumentException;
use Modules\SmsNotifications\Contracts\SmsProvider;

/**
 * SMS services by code. A new service registers a factory in the module provider; nothing else changes.
 */
class ProviderRegistry
{
    /** @var array<string, Closure(): SmsProvider> */
    protected array $factories = [];

    /** @var array<string, SmsProvider> */
    protected array $resolved = [];

    public function add(string $code, Closure $factory): void
    {
        $this->factories[$code] = $factory;
        unset($this->resolved[$code]);
    }

    public function has(string $code): bool
    {
        return isset($this->factories[$code]);
    }

    public function get(string $code): SmsProvider
    {
        if (! $this->has($code)) {
            throw new InvalidArgumentException('Unknown SMS provider.');
        }

        return $this->resolved[$code] ??= ($this->factories[$code])();
    }

    /** @return array<int, string> */
    public function codes(): array
    {
        return array_keys($this->factories);
    }
}
