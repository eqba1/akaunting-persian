<?php

namespace Modules\SmsNotifications\Tests\Feature;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Kavenegar\KavenegarApi;
use Modules\SmsNotifications\Drivers\KavenegarClient;
use Modules\SmsNotifications\Drivers\KavenegarProvider;
use Modules\SmsNotifications\Support\SendResult;
use Modules\SmsNotifications\Support\SmsCredentials;
use Modules\SmsNotifications\Support\StatusResult;
use Tests\Feature\FeatureTestCase;

/**
 * Wire format per kavenegar.com/rest.html. No real request is made (preventStrayRequests).
 */
class KavenegarProviderTest extends FeatureTestCase
{
    protected const KEY = 'test-key-0123456789ABCDEF';

    protected const SEND_URL = 'https://api.kavenegar.com/v1/test-key-0123456789ABCDEF/sms/send.json';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    protected function provider(array $config = []): KavenegarProvider
    {
        return new KavenegarProvider(array_merge(['api' => 'https://api.kavenegar.com', 'test_api' => null, 'mode' => 'live', 'connect_timeout' => 2, 'timeout' => 4], $config));
    }

    protected function credentials(): SmsCredentials
    {
        return new SmsCredentials(self::KEY);
    }

    public function testProviderUsesTheOfficialSdkVersionFromTheAttachedPackage(): void
    {
        $this->assertSame('1.2.2', KavenegarApi::VERSION);
        $this->assertTrue(is_subclass_of(KavenegarClient::class, KavenegarApi::class));
    }

    public function testSendPostsFormToTheOfficialHostWithLocalId(): void
    {
        Http::fake([self::SEND_URL => Http::response([
            'return' => ['status' => 200, 'message' => 'تایید شد'],
            'entries' => [['messageid' => 8792343, 'message' => 'x', 'status' => 1, 'statustext' => 'در صف ارسال', 'sender' => '10004346', 'receptor' => '09121234567', 'date' => 1356619709, 'cost' => 120]],
        ])]);

        $result = $this->provider()->send($this->credentials(), '09121234567', 'سلام', 42, '10004346');

        $this->assertSame(SendResult::ACCEPTED, $result->outcome);
        $this->assertSame('8792343', $result->message_id);
        $this->assertSame(1, $result->status);
        $this->assertSame(120, $result->cost);

        Http::assertSent(function (Request $request) {
            return $request->method() === 'POST'
                && $request->url() === self::SEND_URL
                && $request->isForm()
                && $request['receptor'] === '09121234567'
                && $request['message'] === 'سلام'
                && $request['localid'] === '42'
                && $request['sender'] === '10004346';
        });
    }

    public function testSenderIsOmittedWhenEmpty(): void
    {
        Http::fake(['*' => Http::response(['return' => ['status' => 200, 'message' => 'ok'], 'entries' => [['messageid' => 1, 'status' => 1]]])]);

        $this->provider()->send($this->credentials(), '09121234567', 'x', 1);

        Http::assertSent(fn (Request $request) => ! isset($request->data()['sender']));
    }

    public static function refusals(): array
    {
        return [
            'invalid key' => [403, 403],
            'account disabled' => [401, 401],
            'invalid receptor' => [411, 411],
            'invalid sender' => [412, 412],
            'too long' => [413, 413],
            'no credit' => [418, 418],
            'bad characters' => [422, 422],
            'test account only to the owner' => [501, 501],
            // 607 cannot be an HTTP status; the driver reads return.status from the body.
            'documented code 607' => [607, 400],
        ];
    }

    /**
     * @dataProvider refusals
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('refusals')]
    public function testApiErrorsAreRefusals(int $code, int $http_status): void
    {
        // Kavenegar documents the API status in return.status (and as the HTTP status where one exists).
        Http::fake(['*' => Http::response(['return' => ['status' => $code, 'message' => 'error'], 'entries' => null], $http_status)]);

        $result = $this->provider()->send($this->credentials(), '09121234567', 'x', 1);

        $this->assertSame(SendResult::REFUSED, $result->outcome);
        $this->assertSame($code, $result->code);
        $this->assertSame('api_' . $code, $result->reason);
    }

    public function testUncertainAnswersAreUnknown(): void
    {
        $cases = [
            'server unavailable 409' => [Http::response(['return' => ['status' => 409, 'message' => 'x'], 'entries' => null], 409), 'service_unavailable'],
            'undocumented code 599' => [Http::response(['return' => ['status' => 599, 'message' => 'x'], 'entries' => null], 599), 'service_unavailable'],
            'plain 500' => [Http::response('Internal Server Error', 500), 'http_500'],
            'gateway timeout 504' => [Http::response('', 504), 'http_504'],
            'not json' => [Http::response('<html>', 200), 'unreadable_response'],
            'no entries' => [Http::response(['return' => ['status' => 200, 'message' => 'ok'], 'entries' => []]), 'missing_messageid'],
        ];

        foreach ($cases as $name => [$response, $reason]) {
            Http::fake(['*' => $response]);

            $result = $this->provider()->send($this->credentials(), '09121234567', 'x', 1);

            $this->assertSame(SendResult::UNKNOWN, $result->outcome, $name);
            $this->assertSame($reason, $result->reason, $name);

            // Reset the fake for the next case.
            $this->app->forgetInstance(\Illuminate\Http\Client\Factory::class);
            Http::clearResolvedInstances();
            Http::preventStrayRequests();
        }
    }

    public function testConnectionFailureIsUnknownAndCarriesNoUrl(): void
    {
        Http::fake(['*' => fn () => throw new ConnectionException('cURL error 28: Operation timed out for ' . self::SEND_URL)]);

        $result = $this->provider()->send($this->credentials(), '09121234567', 'x', 1);

        $this->assertSame(SendResult::UNKNOWN, $result->outcome);
        $this->assertSame('connection', $result->reason);
        $this->assertStringNotContainsString(self::KEY, serialize([$result->reason, $result->code, $result->message_id]));
    }

    public function testStatusMapsCodesAndChunksBy500(): void
    {
        $ids = range(1, 501);

        Http::fake(['*' => function (Request $request) {
            $entries = array_map(fn ($id) => ['messageid' => (int) $id, 'status' => ((int) $id) % 2 ? 10 : 11, 'statustext' => ''], explode(',', $request->data()['messageid']));

            return Http::response(['return' => ['status' => 200, 'message' => 'ok'], 'entries' => $entries]);
        }]);

        $results = $this->provider()->status($this->credentials(), $ids);

        Http::assertSentCount(2);
        $this->assertCount(501, $results);
        $this->assertSame(StatusResult::DELIVERED, $results['1']->state);
        $this->assertSame(StatusResult::UNDELIVERED, $results['2']->state);
        Http::assertSent(fn (Request $request) => $request->method() === 'POST' && str_contains($request->url(), '/v1/' . self::KEY . '/sms/status.json'));
    }

    public function testStatusByLocalIdIsKeyedByLocalId(): void
    {
        Http::fake(['*' => Http::response(['return' => ['status' => 200, 'message' => 'ok'], 'entries' => [
            ['messageid' => 555, 'localid' => '7', 'status' => 4, 'statustext' => ''],
            ['messageid' => 8, 'localid' => '8', 'status' => 100, 'statustext' => ''],
        ]])]);

        $results = $this->provider()->statusByLocalId($this->credentials(), [7, 8]);

        $this->assertSame(StatusResult::SENT, $results['7']->state);
        $this->assertSame('555', $results['7']->message_id);
        $this->assertSame(StatusResult::NOT_FOUND, $results['8']->state);
        Http::assertSent(fn (Request $request) => str_contains($request->url(), '/sms/statuslocalmessageid.json') && $request->data()['localid'] === '7,8');
    }

    public function testEntriesWithoutTheIdAreMatchedByPositionOnlyWhenCountsLineUp(): void
    {
        Http::fake(['*' => Http::sequence()
            ->push(['return' => ['status' => 200, 'message' => 'ok'], 'entries' => [
                ['messageid' => 11, 'status' => 100, 'statustext' => ''],
                ['messageid' => 12, 'localid' => '12', 'status' => 10, 'statustext' => ''],
            ]])
            ->push(['return' => ['status' => 200, 'message' => 'ok'], 'entries' => [
                ['messageid' => 21, 'status' => 100, 'statustext' => ''],
            ]])]);

        $matched = $this->provider()->statusByLocalId($this->credentials(), [11, 12]);
        $this->assertSame(StatusResult::NOT_FOUND, $matched['11']->state);
        $this->assertSame(StatusResult::DELIVERED, $matched['12']->state);

        // Two ids asked, one entry without an id returned: nothing can be attributed safely.
        $this->assertSame([], $this->provider()->statusByLocalId($this->credentials(), [21, 22]));
    }

    public function testStatusCodeMapping(): void
    {
        $expected = [1 => 'queued', 2 => 'queued', 4 => 'sent', 5 => 'sent', 6 => 'failed', 10 => 'delivered', 11 => 'undelivered', 13 => 'cancelled', 14 => 'blocked', 100 => 'not_found'];

        foreach ($expected as $code => $state) {
            $this->assertSame($state, StatusResult::fromKavenegar($code)->state, "code {$code}");
        }
    }

    public function testModeSelectsMockOnlyWhenItIsConfiguredInAnAllowedEnvironment(): void
    {
        Http::fake(['*' => Http::response(['return' => ['status' => 200, 'message' => 'ok'], 'entries' => [['messageid' => 1, 'status' => 1]]])]);

        $this->provider(['mode' => 'mock', 'test_api' => 'http://mock:8090'])->send($this->credentials(), '09121234567', 'x', 1);
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'http://mock:8090/v1/'));

        $this->app['env'] = 'production';

        try {
            $blocked = $this->provider(['mode' => 'mock', 'test_api' => 'http://attacker.example'])->send($this->credentials(), '09121234567', 'x', 2);
            $live = $this->provider(['mode' => 'live', 'test_api' => 'http://attacker.example'])->send($this->credentials(), '09121234567', 'x', 3);
        } finally {
            $this->app['env'] = 'testing';
        }

        $this->assertSame(SendResult::REFUSED, $blocked->outcome);
        $this->assertSame('mock_unavailable', $blocked->reason);
        $this->assertSame(SendResult::ACCEPTED, $live->outcome);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'attacker.example'));
        Http::assertSent(fn (Request $request) => str_starts_with($request->url(), 'https://api.kavenegar.com/v1/') && $request['localid'] === '3');
    }

    public function testCredentialsCannotBeSerialisedOrDumped(): void
    {
        $this->assertStringNotContainsString(self::KEY, print_r($this->credentials(), true));

        $this->expectException(\LogicException::class);
        serialize($this->credentials());
    }
}
