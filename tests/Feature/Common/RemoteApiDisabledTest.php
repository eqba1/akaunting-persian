<?php

namespace Tests\Feature\Common;

use App\Traits\Plans;
use App\Traits\SiteApi;
use App\Utilities\Versions;
use GuzzleHttp\Exception\ConnectException;
use Illuminate\Support\Facades\Cache;
use Tests\Feature\FeatureTestCase;

class RemoteApiDisabledTest extends FeatureTestCase
{
    private function client(): object
    {
        return new class() {
            use SiteApi, Plans {
                Plans::siteApiRequest insteadof SiteApi;
                Plans::getResponse insteadof SiteApi;
                Plans::getResponseBody insteadof SiteApi;
                Plans::getResponseData insteadof SiteApi;
            }

            public static function call()
            {
                // A closed local port: an attempt fails at once instead of leaving the machine.
                static::$base_uri = 'http://127.0.0.1:9/';

                return static::siteApiRequest('GET', 'core/version', ['timeout' => 2]);
            }
        };
    }

    public function testNothingIsSentByDefault(): void
    {
        $this->assertFalse(config('marketplace.remote_api'));
        $this->assertNull($this->client()::call());
        $this->assertSame('', Versions::changelog());
    }

    public function testTheSwitchTurnsRequestsBackOn(): void
    {
        config(['marketplace.remote_api' => true]);

        $this->assertInstanceOf(ConnectException::class, $this->client()::call());
    }

    public function testCallersFallBackToInstalledVersionsWithoutLimits(): void
    {
        Cache::flush();

        $this->assertSame([], Versions::getUpdates());
        $this->assertSame(version('short'), Versions::latest('core')->latest);
        $this->assertFalse($this->client()->getPlanLimits());
        $this->loginAs()->get(route('updates.index'))->assertOk();
        $this->get(route('dashboard'))->assertOk();
    }
}
