<?php

namespace Modules\SmsNotifications\Support;

/**
 * Decrypted API key, kept out of logs, dumps and serialisation (queued jobs carry ids, never this).
 */
final class SmsCredentials
{
    public function __construct(
        private string $api_key,
    ) {
    }

    public function apiKey(): string
    {
        return $this->api_key;
    }

    public function __debugInfo(): array
    {
        return ['api_key' => '***'];
    }

    public function __serialize(): array
    {
        throw new \LogicException('SMS credentials must not be serialised.');
    }
}
