<?php

namespace Modules\SmsNotifications\Drivers;

use Kavenegar\Exceptions\ApiException;
use Kavenegar\Exceptions\HttpException;
use LogicException;
use Modules\SmsNotifications\Contracts\SmsProvider;
use Modules\SmsNotifications\Support\SendResult;
use Modules\SmsNotifications\Support\SmsCredentials;
use Modules\SmsNotifications\Support\SmsSettings;
use Modules\SmsNotifications\Support\StatusResult;
use Throwable;

/**
 * Kavenegar REST v1 (kavenegar.com/rest.html):
 *   POST /v1/{API-KEY}/sms/send.json                 receptor, message, sender?, localid (Long; an existing localid is not sent again)
 *   POST /v1/{API-KEY}/sms/status.json               messageid (last 48 hours)
 *   POST /v1/{API-KEY}/sms/statuslocalmessageid.json localid (last 12 hours)
 * Response: {"return": {"status": 200|4xx|5xx, "message": "..."}, "entries": [...]}
 *
 * The API key is part of the URL path, so no URL, exception message or response body is ever put
 * into a result, an exception or a log line.
 */
class KavenegarProvider implements SmsProvider
{
    /**
     * Documented API error codes (kavenegar.com/rest.html) after which nothing was sent. 409 ("server
     * cannot respond") is not here: a send may or may not have happened. Codes that are not documented
     * are treated as unknown too, and resolved by asking for the localid.
     */
    protected const REFUSAL_CODES = [400, 401, 402, 403, 404, 405, 406, 407, 411, 412, 413, 414, 415, 416, 417, 418, 419, 420, 422, 424, 426, 427, 428, 429, 431, 432, 451, 501, 607];

    public function __construct(protected array $config)
    {
    }

    public function code(): string
    {
        return 'kavenegar';
    }

    public function send(SmsCredentials $credentials, string $receptor, string $message, int $local_id, ?string $sender = null): SendResult
    {
        try {
            $entries = $this->client($credentials)->Send(
                $sender !== null && $sender !== '' ? $sender : null,
                $receptor,
                $message,
                null,
                null,
                (string) $local_id,
            );
        } catch (ApiException $e) {
            $code = (int) $e->getCode();

            return in_array($code, self::REFUSAL_CODES, true)
                ? new SendResult(SendResult::REFUSED, $code, reason: 'api_' . $code)
                : new SendResult(SendResult::UNKNOWN, $code, reason: 'service_unavailable');
        } catch (HttpException $e) {
            return new SendResult(SendResult::UNKNOWN, reason: $this->httpFailureReason($e));
        } catch (LogicException $e) {
            return new SendResult(SendResult::REFUSED, reason: $e->getMessage() === 'mock_unavailable' ? 'mock_unavailable' : 'not_configured');
        } catch (Throwable) {
            return new SendResult(SendResult::UNKNOWN, reason: 'connection');
        }

        $entry = $entries[0] ?? null;

        if (! is_object($entry) || empty($entry->messageid)) {
            return new SendResult(SendResult::UNKNOWN, 200, reason: 'missing_messageid');
        }

        return new SendResult(
            SendResult::ACCEPTED,
            200,
            (string) $entry->messageid,
            isset($entry->status) ? (int) $entry->status : null,
            isset($entry->cost) ? (int) $entry->cost : null,
        );
    }

    public function status(SmsCredentials $credentials, array $message_ids): array
    {
        return $this->lookup($credentials, 'sms/status', 'messageid', $message_ids);
    }

    public function findsByLocalId(): bool
    {
        return true;
    }

    public function statusByLocalId(SmsCredentials $credentials, array $local_ids): array
    {
        return $this->lookup($credentials, 'sms/statuslocalmessageid', 'localid', $local_ids);
    }

    /**
     * @return array<string, StatusResult>
     */
    protected function lookup(SmsCredentials $credentials, string $endpoint, string $key, array $ids): array
    {
        $ids = array_values(array_unique(array_map('strval', $ids)));

        if (empty($ids)) {
            return [];
        }

        $results = [];

        // Kavenegar accepts up to 500 ids per call.
        foreach (array_chunk($ids, 500) as $chunk) {
            try {
                $entries = $endpoint === 'sms/status'
                    ? $this->client($credentials)->Status($chunk)
                    : $this->client($credentials)->StatusLocalMessageId($chunk);
            } catch (Throwable) {
                continue;
            }

            // The service answers one entry per requested id, in order. An entry that does not carry the
            // id it answers is matched by position, but only when the counts line up.
            $positional = count($entries) === count($chunk);

            foreach (array_values($entries) as $index => $entry) {
                if (! is_object($entry)) {
                    continue;
                }

                $id = isset($entry->{$key}) ? (string) $entry->{$key} : ($positional ? $chunk[$index] : null);

                if ($id === null) {
                    continue;
                }

                $results[$id] = StatusResult::fromKavenegar(
                    isset($entry->status) ? (int) $entry->status : null,
                    isset($entry->messageid) ? (string) $entry->messageid : null,
                );
            }
        }

        return $results;
    }

    protected function client(SmsCredentials $credentials): KavenegarClient
    {
        return new KavenegarClient($credentials->apiKey(), $this->config, $this->baseUrl());
    }

    protected function baseUrl(): string
    {
        $mode = $this->config['mode'] ?? SmsSettings::current()->mode();

        if ($mode !== SmsSettings::MODE_MOCK) {
            return rtrim((string) $this->config['api'], '/');
        }

        $test = $this->config['test_api'] ?? null;

        if (! empty($test) && app()->environment(['local', 'e2e', 'testing'])) {
            return rtrim((string) $test, '/');
        }

        throw new LogicException('mock_unavailable');
    }

    protected function httpFailureReason(HttpException $exception): string
    {
        if ($exception->getMessage() === 'connection') {
            return 'connection';
        }

        if ($exception->getMessage() === 'unreadable_response') {
            return 'unreadable_response';
        }

        return $exception->getCode() > 0 ? 'http_' . $exception->getCode() : 'connection';
    }
}
