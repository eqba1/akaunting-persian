<?php

namespace Modules\SmsNotifications\Drivers;

use Illuminate\Support\Facades\Http;
use IPPanel\Errors\Error;
use IPPanel\Errors\HttpException;
use IPPanel\HTTPClient;
use IPPanel\Models\Response;
use Throwable;

/**
 * The official IPPanel PHP SDK (ippanel/php-rest-sdk) with the application's transport requirements.
 *
 * \IPPanel\Client builds the documented requests (send, getMessage, fetchStatuses, ...) and accepts an
 * HTTPClient. The SDK's own client is a bare cURL call with a 30-second connect and response timeout.
 * This subclass keeps the SDK's URL building and response parsing, and sends through Laravel's
 * verified, bounded and fakeable HTTP client instead.
 */
class IppanelHttpClient extends HTTPClient
{
    /** Status codes the SDK parses as an API answer (HTTPClient::$_supportedStatusCodes is private). */
    protected const PARSED_STATUSES = [200, 201, 204, 400, 403, 404, 405, 422, 500];

    public function __construct(
        string $base_url,
        protected string $api_key,
        protected array $config,
    ) {
        parent::__construct($base_url, max(1, (int) ($config['timeout'] ?? 15)), []);
    }

    public function request($method = 'GET', $url = '', $data = null, $params = null, $headers = null)
    {
        try {
            $request = Http::acceptJson()
                ->withHeaders(['apikey' => $this->api_key, 'User-Agent' => 'IPPanel/ApiClient/' . \IPPanel\Client::CLIENT_VERSION . ' Akaunting'])
                ->connectTimeout(max(1, (int) ($this->config['connect_timeout'] ?? 5)))
                ->timeout(max(1, (int) ($this->config['timeout'] ?? 15)));

            $target = $this->getBasedURL($url, $params);

            $response = $method === 'POST'
                ? $request->asJson()->post($target, $data ?? [])
                : $request->get($target);
        } catch (Throwable) {
            // Never carry the request into the exception: the headers hold the API key.
            throw new HttpException('connection');
        }

        if (! in_array($response->status(), self::PARSED_STATUSES, true)) {
            throw new HttpException('unexpected http error occurred', $response->status());
        }

        $payload = json_decode($response->body());

        if (! $payload) {
            throw new Error('unreadable_response', $response->status());
        }

        $parsed = new Response();
        $parsed->fromJSON($payload);

        if ($error = Error::parseErrors($parsed)) {
            throw $error;
        }

        return $parsed;
    }
}
