<?php

namespace Modules\SmsNotifications\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use IPPanel\Client;
use IPPanel\HTTPClient;
use Modules\SmsNotifications\Drivers\IppanelHttpClient;
use Modules\SmsNotifications\Drivers\IppanelProvider;
use Modules\SmsNotifications\Drivers\ProviderRegistry;
use Modules\SmsNotifications\Support\SendResult;
use Modules\SmsNotifications\Support\SmsCredentials;
use Modules\SmsNotifications\Support\StatusResult;
use Tests\Feature\FeatureTestCase;

/**
 * IPPanel through its official SDK (ippanel/php-rest-sdk). No real request is made (preventStrayRequests).
 */
class IppanelProviderTest extends FeatureTestCase
{
    protected const KEY = 'ippanel-key-0123456789ABCDEF';

    protected const SEND_URL = 'https://api2.ippanel.com/api/v1/sms/send/webservice/single';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function provider(array $config = []): IppanelProvider
    {
        return new IppanelProvider(array_merge(['api' => 'https://api2.ippanel.com/api/v1', 'test_api' => null, 'mode' => 'live', 'connect_timeout' => 2, 'timeout' => 4], $config));
    }

    protected function credentials(): SmsCredentials
    {
        return new SmsCredentials(self::KEY);
    }

    public function testDriverIsBuiltOnTheOfficialSdk(): void
    {
        $this->assertSame('2.0.0', Client::CLIENT_VERSION);
        $this->assertTrue(is_subclass_of(IppanelHttpClient::class, HTTPClient::class));
        $this->assertSame('ippanel', app(ProviderRegistry::class)->get('ippanel')->code());
        $this->assertFalse($this->provider()->findsByLocalId());
    }

    public function testSendPostsJsonWithTheKeyInAHeaderNeverInTheUrl(): void
    {
        Http::fake([self::SEND_URL => Http::response(['status' => 'OK', 'code' => 200, 'errorMessage' => '', 'data' => ['message_id' => 987654]])]);

        $result = $this->provider()->send($this->credentials(), '09121234567', 'سلام', 42, '+983000505');

        $this->assertSame(SendResult::ACCEPTED, $result->outcome);
        $this->assertSame('987654', $result->message_id);

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && $request->url() === self::SEND_URL
                && $request->isJson()
                && $request->hasHeader('apikey', self::KEY)
                && ! str_contains($request->url(), self::KEY)
                && $request['sender'] === '+983000505'
                && $request['recipient'] === ['989121234567']
                && $request['message'] === 'سلام'
                && $request['description']['summary'] === 'akaunting:42';
        });
    }

    public function testPatternSendPostsTheCodeAndVariables(): void
    {
        Http::fake(['https://api2.ippanel.com/api/v1/sms/pattern/normal/send' => Http::sequence()
            ->push(['status' => 'OK', 'code' => 200, 'errorMessage' => '', 'data' => ['message_id' => 4242]])
            ->push(['status' => 'ERROR', 'code' => 422, 'errorMessage' => ['code' => ['invalid']], 'data' => null], 422)]);

        $result = $this->provider()->sendPattern($this->credentials(), '09121234567', 't2cfmnyo0c', ['customer' => 'علی', 'invoice_number' => 'INV-1', 'count' => 3], 7, '+983000505');

        $this->assertSame(SendResult::ACCEPTED, $result->outcome);
        $this->assertSame('4242', $result->message_id);

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && str_ends_with($request->url(), '/sms/pattern/normal/send')
                && $request->hasHeader('apikey', self::KEY)
                && $request['code'] === 't2cfmnyo0c'
                && $request['sender'] === '+983000505'
                && $request['recipient'] === '989121234567'
                && $request['variable'] === ['customer' => 'علی', 'invoice_number' => 'INV-1', 'count' => '3'];
        });

        // An unknown or unapproved pattern is a refusal, like any validation error.
        $this->assertSame(SendResult::REFUSED, $this->provider()->sendPattern($this->credentials(), '09121234567', 'nope', [], 8, '+983000505')->outcome);
        $this->assertSame('sender_required', $this->provider()->sendPattern($this->credentials(), '09121234567', 'x', [], 9, null)->reason);
    }

    public function testASenderNumberIsRequired(): void
    {
        Http::fake();

        $result = $this->provider()->send($this->credentials(), '09121234567', 'x', 1, null);

        $this->assertSame(SendResult::REFUSED, $result->outcome);
        $this->assertSame('sender_required', $result->reason);
        Http::assertNothingSent();
    }

    public function testValidationAndAuthErrorsAreRefusals(): void
    {
        Http::fake([self::SEND_URL => Http::response(['status' => 'ERROR', 'code' => 422, 'errorMessage' => ['recipient' => ['invalid']], 'data' => null], 422)]);

        $result = $this->provider()->send($this->credentials(), '09121234567', 'x', 1, '+983000505');

        $this->assertSame(SendResult::REFUSED, $result->outcome);
        $this->assertSame(422, $result->code);
        $this->assertSame('ippanel_422', $result->reason);
    }

    public function testUncertainAnswersAreUnknownAndCarryNoKey(): void
    {
        Http::fake([self::SEND_URL => Http::response('bad gateway', 502)]);
        $gateway = $this->provider()->send($this->credentials(), '09121234567', 'x', 1, '+983000505');
        $this->assertSame(SendResult::UNKNOWN, $gateway->outcome);
        $this->assertSame('http_502', $gateway->reason);

        Http::fake([self::SEND_URL => fn () => throw new ConnectionException('cURL error 28 for ' . self::SEND_URL . ' apikey ' . self::KEY)]);
        $timeout = $this->provider()->send($this->credentials(), '09121234567', 'x', 2, '+983000505');
        $this->assertSame(SendResult::UNKNOWN, $timeout->outcome);
        $this->assertSame('connection', $timeout->reason);
        $this->assertStringNotContainsString(self::KEY, serialize([$gateway, $timeout]));

        // A 200 without a message id: the message may have been accepted.
        Http::fake([self::SEND_URL => Http::response(['status' => 'OK', 'code' => 200, 'errorMessage' => '', 'data' => []])]);
        $this->assertSame(SendResult::UNKNOWN, $this->provider()->send($this->credentials(), '09121234567', 'x', 3, '+983000505')->outcome);
    }

    public function testStatusReadsTheRecipientDelivery(): void
    {
        Http::fake([
            'api2.ippanel.com/api/v1/sms/message/show-recipient/message-id/111*' => Http::response(['status' => 'OK', 'code' => 200, 'errorMessage' => '', 'data' => ['deliveries' => [['recipient' => '989121234567', 'status' => 'delivered']]], 'meta' => ['total' => 1]]),
            'api2.ippanel.com/api/v1/sms/message/show-recipient/message-id/222*' => Http::response(['status' => 'OK', 'code' => 200, 'errorMessage' => '', 'data' => ['deliveries' => [['recipient' => '989121234567', 'status' => 'failed']]], 'meta' => ['total' => 1]]),
        ]);

        $results = $this->provider()->status($this->credentials(), ['111', '222', 'not-a-number']);

        $this->assertSame(StatusResult::DELIVERED, $results['111']->state);
        $this->assertSame(StatusResult::UNDELIVERED, $results['222']->state);
        $this->assertArrayNotHasKey('not-a-number', $results);
        $this->assertSame([], $this->provider()->statusByLocalId($this->credentials(), [1, 2]));
    }

    public function testNumbersAreSentInInternationalForm(): void
    {
        $this->assertSame('989121234567', IppanelProvider::international('09121234567'));
        $this->assertSame('989121234567', IppanelProvider::international('989121234567'));
    }
}
