<?php

namespace Modules\SmsNotifications\Drivers;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Kavenegar\Exceptions\ApiException;
use Kavenegar\Exceptions\HttpException;
use Kavenegar\KavenegarApi;
use Throwable;

/**
 * The official Kavenegar PHP SDK with the application's transport requirements.
 *
 * KavenegarApi builds the documented parameters in Send(), Status() and
 * StatusLocalMessageId(). Its bundled cURL transport disables TLS verification,
 * has no timeout and hard-codes the production host. This subclass keeps the SDK
 * API while supplying Laravel's verified, bounded and fakeable HTTP transport.
 */
class KavenegarClient extends KavenegarApi
{
    public function __construct(
        protected string $key,
        protected array $config,
        protected string $api,
    ) {
        // Deliberately do not call the SDK constructor: it exits the PHP process
        // for invalid environment input instead of throwing an exception.
    }

    protected function get_path($method, $base = 'sms')
    {
        return rtrim($this->api, '/')
            . '/v1/' . rawurlencode($this->key)
            . '/' . rawurlencode((string) $base)
            . '/' . rawurlencode((string) $method) . '.json';
    }

    protected function execute($url, $data = null)
    {
        try {
            $response = Http::acceptJson()
                ->connectTimeout(max(1, (int) ($this->config['connect_timeout'] ?? 5)))
                ->timeout(max(1, (int) ($this->config['timeout'] ?? 15)))
                ->asForm()
                ->post($url, array_filter((array) $data, static fn ($value) => $value !== null && $value !== ''));
        } catch (Throwable) {
            // Never carry the URL into the exception because it contains the API key.
            throw new HttpException('connection');
        }

        return $this->entriesOrFail($response);
    }

    /** @return array<int, object> */
    protected function entriesOrFail(Response $response): array
    {
        $payload = $response->json();

        if (! is_array($payload)) {
            $reason = $response->serverError() ? 'http_failure' : 'unreadable_response';

            throw new HttpException($reason, $response->status());
        }

        $status = data_get($payload, 'return.status');

        if (! is_numeric($status)) {
            throw new HttpException('unreadable_response', $response->status());
        }

        $status = (int) $status;

        if ($status !== 200) {
            throw new ApiException('service_error', $status);
        }

        $entries = $payload['entries'] ?? [];

        if (! is_array($entries)) {
            return [];
        }

        return array_values(array_map(static fn ($entry) => (object) $entry, $entries));
    }
}
