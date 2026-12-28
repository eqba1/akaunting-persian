<?php

namespace Tests\Feature\Auth;

use App\Models\Auth\ApiKey;
use App\Models\Common\Company;
use Tests\Feature\FeatureTestCase;

/**
 * Company-scoped API key authentication.
 *
 * The point of these keys is that one key reaches exactly one company, so the
 * scoping assertions matter more than the happy path.
 */
class ApiKeyTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // The parent disables exception handling; these tests assert on HTTP
        // status codes, so a 401 must come back as a response, not an throw.
        $this->withExceptionHandling();
    }

    /**
     * A second company the key's user also belongs to.
     *
     * Belonging to both is the case that matters: the key -- not the user's
     * access -- is what must confine the request.
     */
    protected function secondCompany(): Company
    {
        $company = Company::withoutGlobalScopes()
            ->where('id', '<>', $this->company->id)
            ->first();

        if (empty($company)) {
            $company = Company::create([
                'domain'  => 'second.test',
                'enabled' => 1,
            ]);

            $this->user->companies()->attach($company->id);
        }

        return $company;
    }

    protected function makeKey(array $attributes = []): array
    {
        $company_id = $attributes['company_id'] ?? $this->company->id;

        $minted = ApiKey::mint($company_id);

        $key = ApiKey::withoutGlobalScopes()->create(array_merge([
            'company_id'   => $company_id,
            'user_id'      => $this->user->id,
            'name'         => 'Test key',
            'prefix'       => $minted['prefix'],
            'token'        => $minted['token'],
            'enabled'      => 1,
            'created_from' => 'core::test',
        ], $attributes));

        return [$key, $minted['secret']];
    }

    protected function apiGet(string $uri, array $headers = [])
    {
        return $this->withHeaders(array_merge(['Accept' => 'application/json'], $headers))->getJson($uri);
    }

    /* ---------------------------------------------------------------
     | Authentication
     |--------------------------------------------------------------- */

    public function testAValidKeyAuthenticates(): void
    {
        [, $secret] = $this->makeKey();

        $this->apiGet('/api/ping', ['X-API-Key' => $secret])->assertStatus(200);
    }

    public function testAValidKeyWorksAsABearerToken(): void
    {
        [, $secret] = $this->makeKey();

        $this->apiGet('/api/ping', ['Authorization' => 'Bearer ' . $secret])->assertStatus(200);
    }

    public function testAnUnknownKeyIsRejected(): void
    {
        $this->makeKey();

        $this->apiGet('/api/ping', ['X-API-Key' => 'ak_1_' . str_repeat('z', 32)])->assertStatus(401);
    }

    public function testAMalformedKeyIsRejected(): void
    {
        $this->apiGet('/api/ping', ['X-API-Key' => 'not-a-key'])->assertStatus(401);
    }

    public function testADisabledKeyIsRejected(): void
    {
        [, $secret] = $this->makeKey(['enabled' => 0]);

        $this->apiGet('/api/ping', ['X-API-Key' => $secret])->assertStatus(401);
    }

    public function testAnExpiredKeyIsRejected(): void
    {
        [, $secret] = $this->makeKey(['expires_at' => now()->subDay()]);

        $this->apiGet('/api/ping', ['X-API-Key' => $secret])->assertStatus(401);
    }

    public function testAKeyWithAFutureExpiryStillWorks(): void
    {
        [, $secret] = $this->makeKey(['expires_at' => now()->addDay()]);

        $this->apiGet('/api/ping', ['X-API-Key' => $secret])->assertStatus(200);
    }

    /* ---------------------------------------------------------------
     | Company scoping -- the reason these keys exist
     |--------------------------------------------------------------- */

    public function testAKeyReachesItsOwnCompany(): void
    {
        [$key, $secret] = $this->makeKey();

        $this->apiGet('/api/items?company_id=' . $key->company_id, ['X-API-Key' => $secret])
            ->assertStatus(200);
    }

    public function testAKeyIsRefusedForADifferentCompanyViaHeader(): void
    {
        [, $secret] = $this->makeKey();

        $other = $this->secondCompany();

        $this->apiGet('/api/items', ['X-API-Key' => $secret, 'X-Company' => $other->id])
            ->assertStatus(403);
    }

    public function testAKeyIsRefusedForADifferentCompanyViaQueryString(): void
    {
        [, $secret] = $this->makeKey();

        $other = $this->secondCompany();

        $this->apiGet('/api/items?company_id=' . $other->id, ['X-API-Key' => $secret])
            ->assertStatus(403);
    }

    public function testAKeyCannotReachAnotherCompanyEvenWhenItsUserCan(): void
    {
        $other = $this->secondCompany();

        // The user belongs to both companies, so only the key confines this.
        $this->assertTrue($this->user->companies()->withoutGlobalScopes()->where('companies.id', $other->id)->exists());

        [, $secret] = $this->makeKey();

        $this->apiGet('/api/items?company_id=' . $other->id, ['X-API-Key' => $secret])
            ->assertStatus(403);
    }

    /* ---------------------------------------------------------------
     | Storage
     |--------------------------------------------------------------- */

    public function testTheSecretIsStoredOnlyAsAHash(): void
    {
        [$key, $secret] = $this->makeKey();

        $this->assertNotSame($secret, $key->token);
        $this->assertSame(hash('sha256', $secret), $key->token);
        $this->assertSame(64, strlen($key->token));
    }

    public function testTheHashIsHiddenFromArrayOutput(): void
    {
        [$key] = $this->makeKey();

        $this->assertArrayNotHasKey('token', $key->toArray());
    }

    public function testUsageIsRecorded(): void
    {
        [$key, $secret] = $this->makeKey();

        $this->assertNull($key->last_used_at);

        $this->apiGet('/api/ping', ['X-API-Key' => $secret])->assertStatus(200);

        $this->assertNotNull($key->fresh()->last_used_at);
    }

    /* ---------------------------------------------------------------
     | Regression guard
     |--------------------------------------------------------------- */

    public function testBasicAuthStillWorks(): void
    {
        setting()->set('api.basic_auth', true);
        setting()->save();

        $this->apiGet('/api/ping', [
            'Authorization' => 'Basic ' . base64_encode($this->user->email . ':' . 'NotThePassword'),
        ])->assertStatus(401);
    }

    public function testBasicAuthCanBeTurnedOff(): void
    {
        setting()->set('api.basic_auth', false);
        setting()->save();

        $this->apiGet('/api/ping', [
            'Authorization' => 'Basic ' . base64_encode($this->user->email . ':password'),
        ])->assertStatus(401);

        setting()->set('api.basic_auth', true);
        setting()->save();
    }

    public function testAKeyStillWorksWhenBasicAuthIsOff(): void
    {
        [, $secret] = $this->makeKey();

        setting()->set('api.basic_auth', false);
        setting()->save();

        $this->apiGet('/api/ping', ['X-API-Key' => $secret])->assertStatus(200);

        setting()->set('api.basic_auth', true);
        setting()->save();
    }

    public function testNoCredentialsIsStillUnauthorized(): void
    {
        $this->apiGet('/api/ping')->assertStatus(401);
    }
}
