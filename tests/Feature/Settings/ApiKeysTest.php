<?php

namespace Tests\Feature\Settings;

use App\Jobs\Auth\CreateApiKey;
use App\Models\Auth\ApiKey;
use Tests\Feature\FeatureTestCase;

class ApiKeysTest extends FeatureTestCase
{
    public function testDocumentationLinkAndPageUseRegisteredApiRoutes(): void
    {
        $this->loginAs()->get(route('api-keys.index'))->assertOk()
            ->assertSee(route('api-keys.documentation'), false);
        $this->get(route('api-keys.documentation'))->assertOk()
            ->assertSee(route('api.ping'), false)
            ->assertSee(route('api.documents.index'), false)
            ->assertSee('X-API-Key')->assertSee('$API_KEY');
    }

    public function testItSeesTheApiKeyList(): void
    {
        $this->loginAs()
            ->get(route('api-keys.index'))
            ->assertStatus(200)
            ->assertSeeTextInOrder([trans_choice('api_keys.api_keys', 2)]);
    }

    public function testItSeesTheCreateForm(): void
    {
        $this->loginAs()
            ->get(route('api-keys.create'))
            ->assertStatus(200);
    }

    public function testItCreatesAKey(): void
    {
        $request = $this->getRequest();

        $this->loginAs()
            ->post(route('api-keys.store'), $request)
            ->assertStatus(200);

        $this->assertDatabaseHas('api_keys', [
            'name' => $request['name'],
            'company_id' => $this->company->id,
        ]);
    }

    public function testTheSecretIsShownOnceAndNotStored(): void
    {
        $request = $this->getRequest();

        $this->loginAs()->post(route('api-keys.store'), $request)->assertStatus(200);

        $secret = session(\App\Http\Controllers\Settings\ApiKeys::NEW_SECRET_KEY);

        $this->assertNotEmpty($secret, 'The plaintext secret should be flashed once.');
        $this->assertStringStartsWith('ak_' . $this->company->id . '_', $secret);

        // Nothing anywhere in the table may equal the plaintext secret.
        $this->assertDatabaseMissing('api_keys', ['token' => $secret]);
        $this->assertDatabaseHas('api_keys', ['token' => hash('sha256', $secret)]);
    }

    public function testTheKeyIsScopedToTheCurrentCompany(): void
    {
        $request = $this->getRequest();

        $this->loginAs()->post(route('api-keys.store'), $request)->assertStatus(200);

        $key = ApiKey::withoutGlobalScopes()->where('name', $request['name'])->first();

        $this->assertSame($this->company->id, $key->company_id);
    }

    public function testItUpdatesAKey(): void
    {
        $key = $this->createKey();

        $request = $this->getRequest(['name' => 'Renamed key']);

        $this->loginAs()
            ->patch(route('api-keys.update', $key->id), $request)
            ->assertStatus(200);

        $this->assertDatabaseHas('api_keys', ['id' => $key->id, 'name' => 'Renamed key']);
    }

    public function testUpdatingDoesNotChangeTheSecret(): void
    {
        $key = $this->createKey();
        $token_before = $key->token;

        $this->loginAs()
            ->patch(route('api-keys.update', $key->id), $this->getRequest(['name' => 'Renamed']))
            ->assertStatus(200);

        $this->assertSame($token_before, $key->fresh()->token);
    }

    public function testItDisablesAndEnablesAKey(): void
    {
        $key = $this->createKey();

        $this->loginAs()->get(route('api-keys.disable', $key->id))->assertStatus(200);
        $this->assertFalse((bool) $key->fresh()->enabled);

        $this->loginAs()->get(route('api-keys.enable', $key->id))->assertStatus(200);
        $this->assertTrue((bool) $key->fresh()->enabled);
    }

    public function testItDeletesAKey(): void
    {
        $key = $this->createKey();

        $this->loginAs()
            ->delete(route('api-keys.destroy', $key->id))
            ->assertStatus(200);

        $this->assertSoftDeleted('api_keys', ['id' => $key->id]);
    }

    public function testItRejectsAUserFromAnotherCompany(): void
    {
        // The parent disables exception handling, so validation would throw
        // rather than return a response.
        $this->withExceptionHandling();

        $request = $this->getRequest(['user_id' => 999999]);

        $this->loginAs()
            ->post(route('api-keys.store'), $request)
            ->assertStatus(302)
            ->assertSessionHasErrors('user_id');

        $this->assertDatabaseMissing('api_keys', ['name' => $request['name']]);
    }

    public function testTheUserValidationMessageIsTranslated(): void
    {
        // en-GB is the fallback locale, so a key missing there renders raw.
        $this->assertNotSame(
            'api_keys.error.user_not_in_company',
            trans('api_keys.error.user_not_in_company')
        );
    }

    protected function createKey(): ApiKey
    {
        $request = $this->getRequest();

        $job = new CreateApiKey(request()->merge($request));

        return $job->handle();
    }

    protected function getRequest(array $overrides = []): array
    {
        return array_merge([
            'company_id' => $this->company->id,
            'user_id'    => $this->user->id,
            'name'       => $this->faker->text(20),
            'expires_at' => null,
            'enabled'    => 1,
        ], $overrides);
    }
}
