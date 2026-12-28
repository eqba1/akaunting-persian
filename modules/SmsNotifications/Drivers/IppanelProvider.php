<?php

namespace Modules\SmsNotifications\Drivers;

use IPPanel\Client;
use IPPanel\Errors\Error;
use IPPanel\Errors\HttpException;
use LogicException;
use Modules\SmsNotifications\Contracts\SendsPatterns;
use Modules\SmsNotifications\Contracts\SmsProvider;
use Modules\SmsNotifications\Support\SendResult;
use Modules\SmsNotifications\Support\SmsCredentials;
use Modules\SmsNotifications\Support\SmsSettings;
use Modules\SmsNotifications\Support\StatusResult;
use Throwable;

/**
 * IPPanel through its official SDK (ippanel/php-rest-sdk, \IPPanel\Client):
 *   send()          POST /sms/send/webservice/single   sender, recipient[], message, description
 *   sendPattern()   POST /sms/pattern/normal/send      code, sender, recipient, variable{}
 *   fetchStatuses() GET  /sms/message/show-recipient/message-id/{id}
 * The API key travels in the "apikey" header, never in a URL, a result or a log line.
 *
 * IPPanel has no equivalent of Kavenegar's localid: a send whose answer was lost cannot be looked up by
 * our own id, so statusByLocalId() finds nothing and the outbox leaves such a message for review
 * instead of risking a second SMS.
 */
class IppanelProvider implements SendsPatterns, SmsProvider
{
    /** API answers after which nothing was sent (IPPanel\Errors\ResponseCodes and validation errors). */
    protected const REFUSAL_CODES = [400, 401, 403, 404, 405, 422];

    public function __construct(protected array $config)
    {
    }

    public function code(): string
    {
        return 'ippanel';
    }

    public function send(SmsCredentials $credentials, string $receptor, string $message, int $local_id, ?string $sender = null): SendResult
    {
        if ($sender === null || $sender === '') {
            // IPPanel has no default line: the originator number is required.
            return new SendResult(SendResult::REFUSED, reason: 'sender_required');
        }

        return $this->attempt(fn () => $this->client($credentials)->send($sender, [self::international($receptor)], $message, 'akaunting:' . $local_id));
    }

    /**
     * POST /sms/pattern/normal/send (code, sender, recipient, variable): the pattern's text and variable
     * names are defined and approved in the IPPanel panel; only the values are sent.
     */
    public function sendPattern(SmsCredentials $credentials, string $receptor, string $pattern_code, array $values, int $local_id, ?string $sender = null): SendResult
    {
        if ($sender === null || $sender === '') {
            return new SendResult(SendResult::REFUSED, reason: 'sender_required');
        }

        $values = array_map('strval', $values);

        return $this->attempt(fn () => $this->client($credentials)->sendPattern($pattern_code, $sender, self::international($receptor), $values));
    }

    /** One SDK call, mapped to accepted / refused / unknown. */
    protected function attempt(callable $call): SendResult
    {
        try {
            $message_id = $call();
        } catch (Error $e) {
            $code = (int) $e->code();

            return in_array($code, self::REFUSAL_CODES, true)
                ? new SendResult(SendResult::REFUSED, $code, reason: 'ippanel_' . $code)
                : new SendResult(SendResult::UNKNOWN, $code ?: null, reason: 'service_unavailable');
        } catch (HttpException $e) {
            return new SendResult(SendResult::UNKNOWN, reason: $e->getMessage() === 'connection' ? 'connection' : 'http_' . $e->getCode());
        } catch (LogicException $e) {
            return new SendResult(SendResult::REFUSED, reason: $e->getMessage() === 'mock_unavailable' ? 'mock_unavailable' : 'not_configured');
        } catch (Throwable) {
            // Includes the SDK's "returned response not valid": the message may have been accepted.
            return new SendResult(SendResult::UNKNOWN, reason: 'missing_messageid');
        }

        return new SendResult(SendResult::ACCEPTED, 200, (string) $message_id);
    }

    public function status(SmsCredentials $credentials, array $message_ids): array
    {
        $results = [];

        foreach (array_values(array_unique(array_map('strval', $message_ids))) as $id) {
            if (! ctype_digit($id)) {
                continue;
            }

            try {
                [$statuses] = $this->client($credentials)->fetchStatuses((int) $id, 0, 10);
            } catch (Throwable) {
                continue;
            }

            $recipient = $statuses[0] ?? null;

            if ($recipient) {
                $results[$id] = StatusResult::fromIppanel((string) $recipient->status, $id);
            }
        }

        return $results;
    }

    public function findsByLocalId(): bool
    {
        return false;
    }

    public function statusByLocalId(SmsCredentials $credentials, array $local_ids): array
    {
        return [];
    }

    /** 09121234567 → 989121234567, the form IPPanel's examples use. */
    public static function international(string $receptor): string
    {
        return preg_match('/^0(9\d{9})$/', $receptor, $m) ? '98' . $m[1] : $receptor;
    }

    protected function client(SmsCredentials $credentials): Client
    {
        return new Client($credentials->apiKey(), new IppanelHttpClient($this->baseUrl(), $credentials->apiKey(), $this->config));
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
}
