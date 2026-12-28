<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Settings;
use App\Models\Auth\ApiKey;
use App\Models\Common\McpRequest;
use Tests\Feature\FeatureTestCase;

class McpSettingsTest extends FeatureTestCase
{
    public function testTheSettingsPageTurnsMcpOnAndSwitchesGroupsOff(): void
    {
        $this->assertFalse(Settings::enabled());

        $this->loginAs()
            ->get(route('settings.mcp.edit'))
            ->assertOk()
            ->assertSee(Settings::endpoint())
            ->assertSee('claude mcp add', false);

        $this->loginAs()
            ->patch(route('settings.mcp.update'), [
                '_prefix' => 'mcp',
                'enabled' => '1',
                'group_payments' => '0',
            ])
            ->assertOk();

        $this->assertTrue(Settings::enabled());
        $this->assertFalse(Settings::groupEnabled('payments'));
        $this->assertTrue(Settings::groupEnabled('invoices'));
    }

    public function testTheSettingsMenuLinksToMcp(): void
    {
        $this->loginAs()
            ->get(route('settings.company.edit'))
            ->assertOk()
            ->assertSee(route('settings.mcp.edit'), false);
    }

    public function testTheRequestLogListsAndShowsRequests(): void
    {
        $accepted = McpRequest::create([
            'company_id' => $this->company->id, 'method' => 'tools/call', 'tool' => 'create_invoice',
            'arguments' => json_encode(['customer_id' => 5]), 'status' => McpRequest::STATUS_SUCCESS,
            'message' => 'Created invoice INV-00001', 'http_status' => 200, 'duration_ms' => 42,
        ]);

        McpRequest::create([
            'company_id' => $this->company->id, 'method' => 'tools/call', 'tool' => 'create_customer',
            'status' => McpRequest::STATUS_REJECTED, 'reason' => 'forbidden', 'http_status' => 200,
        ]);

        // Another company's log is never shown.
        McpRequest::create(['company_id' => 999, 'method' => 'tools/list', 'tool' => 'secret_tool', 'status' => McpRequest::STATUS_SUCCESS]);

        $this->loginAs()
            ->get(route('mcp-requests.index'))
            ->assertOk()
            ->assertSee('create_invoice')
            ->assertSee('create_customer')
            ->assertSee(trans('mcp.reasons.forbidden'))
            ->assertDontSee('secret_tool');

        $this->loginAs()
            ->get(route('mcp-requests.index', ['search' => 'status:rejected']))
            ->assertOk()
            ->assertSee('create_customer')
            ->assertDontSee('create_invoice');

        $this->loginAs()
            ->get(route('mcp-requests.show', $accepted->id))
            ->assertOk()
            ->assertSee('Created invoice INV-00001')
            ->assertSee('customer_id');
    }

    public function testOldLogRowsArePruned(): void
    {
        $old = McpRequest::create(['company_id' => $this->company->id, 'method' => 'ping', 'status' => McpRequest::STATUS_SUCCESS]);
        $old->forceFill(['created_at' => now()->subDays((int) config('mcp.log_retention_days') + 1)])->save();

        $recent = McpRequest::create(['company_id' => $this->company->id, 'method' => 'ping', 'status' => McpRequest::STATUS_SUCCESS]);

        $this->artisan('model:prune', ['--model' => [McpRequest::class]])->assertSuccessful();

        $this->assertDatabaseMissing('mcp_requests', ['id' => $old->id]);
        $this->assertDatabaseHas('mcp_requests', ['id' => $recent->id]);
    }

    public function testApiKeysGetAnMcpAccessLevel(): void
    {
        $this->loginAs()->get(route('api-keys.create'))->assertOk()->assertSee(trans('api_keys.mcp_scope'));

        $this->loginAs()
            ->post(route('api-keys.store'), ['name' => 'Claude', 'user_id' => $this->user->id, 'mcp_scope' => 'read'])
            ->assertOk();

        $key = ApiKey::where('name', 'Claude')->firstOrFail();
        $this->assertSame(ApiKey::MCP_READ, $key->mcp_scope);

        $this->loginAs()
            ->patch(route('api-keys.update', $key->id), ['name' => 'Claude', 'user_id' => $this->user->id, 'mcp_scope' => 'none', 'enabled' => 1])
            ->assertOk();

        $this->assertNull($key->fresh()->mcp_scope);
    }
}
