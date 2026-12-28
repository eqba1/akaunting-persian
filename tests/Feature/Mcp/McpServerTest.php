<?php

namespace Tests\Feature\Mcp;

use App\Models\Auth\ApiKey;
use App\Models\Common\Contact;
use App\Models\Common\Item;
use App\Models\Common\McpRequest;
use App\Models\Document\Document;
use App\Models\Sale\PostalLabel;
use Tests\Feature\FeatureTestCase;

class McpServerTest extends FeatureTestCase
{
    protected int $rpc_id = 0;

    protected function setUp(): void
    {
        parent::setUp();

        // Status codes are asserted, so errors must come back as responses.
        $this->withExceptionHandling();
    }

    protected function enableMcp(bool $enabled = true): void
    {
        setting()->set('mcp.enabled', $enabled ? '1' : '0');
        setting()->save();
    }

    /** @return array{0: ApiKey, 1: string} */
    protected function makeKey(?string $scope = ApiKey::MCP_WRITE, array $attributes = []): array
    {
        $minted = ApiKey::mint($this->company->id);

        $key = ApiKey::withoutGlobalScopes()->create(array_merge([
            'company_id' => $this->company->id,
            'user_id' => $this->user->id,
            'name' => 'AI client',
            'prefix' => $minted['prefix'],
            'token' => $minted['token'],
            'enabled' => 1,
            'mcp_scope' => $scope,
        ], $attributes));

        return [$key, $minted['secret']];
    }

    protected function rpc(string $secret, string $method, array $params = [], array $headers = [])
    {
        return $this->withHeaders(array_merge([
            'Authorization' => 'Bearer ' . $secret,
            'Accept' => 'application/json, text/event-stream',
        ], $headers))->postJson('/mcp', [
            'jsonrpc' => '2.0',
            'id' => ++$this->rpc_id,
            'method' => $method,
            'params' => (object) $params,
        ]);
    }

    protected function callTool(string $secret, string $tool, array $arguments = [])
    {
        return $this->rpc($secret, 'tools/call', ['name' => $tool, 'arguments' => (object) $arguments]);
    }

    protected function lastLog(): McpRequest
    {
        return McpRequest::allCompanies()->orderByDesc('id')->firstOrFail();
    }

    public function testInitializeNegotiatesTheVersionAndStartsASession(): void
    {
        $this->enableMcp();
        [, $secret] = $this->makeKey();

        $response = $this->rpc($secret, 'initialize', [
            'protocolVersion' => '2025-06-18',
            'capabilities' => (object) [],
            'clientInfo' => ['name' => 'claude-code', 'version' => '2.0.0'],
        ]);

        $response->assertOk()
            ->assertJsonPath('result.protocolVersion', '2025-06-18')
            ->assertJsonPath('result.serverInfo.name', 'akaunting-fa')
            ->assertJsonStructure(['result' => ['capabilities' => ['tools', 'resources', 'prompts'], 'instructions']]);

        $session = $response->headers->get('Mcp-Session-Id');
        $this->assertNotEmpty($session);

        // An unknown version gets the newest one offered.
        $this->rpc($secret, 'initialize', ['protocolVersion' => '1999-01-01'])
            ->assertJsonPath('result.protocolVersion', config('mcp.protocol_versions')[0]);

        // Later requests in the session are attributed to the client.
        $this->rpc($secret, 'ping', [], ['Mcp-Session-Id' => $session])->assertOk();

        $log = $this->lastLog();
        $this->assertSame('ping', $log->method);
        $this->assertSame('claude-code', $log->client_name);
        $this->assertSame($session, $log->session_id);
        $this->assertSame(McpRequest::STATUS_SUCCESS, $log->status);
    }

    public function testTheFirewallDoesNotTreatUrlsInMcpMessagesAsAnAttack(): void
    {
        // Claude Code sends its website and icon URLs in initialize; the RFI filter used to block the IP for that.
        config(['firewall.enabled' => true, 'firewall.middleware.rfi.enabled' => true]);

        $this->enableMcp();
        [, $secret] = $this->makeKey();

        for ($i = 0; $i < 4; $i++) {
            $this->rpc($secret, 'initialize', [
                'protocolVersion' => '2025-11-25',
                'clientInfo' => ['name' => 'claude-code', 'version' => '2', 'websiteUrl' => 'https://claude.com/claude-code'],
            ])->assertOk();
        }

        $this->callTool($secret, 'create_customer', ['name' => 'Web shop', 'website' => 'https://shop.example'])
            ->assertOk()
            ->assertJsonPath('result.isError', false);
    }

    public function testNotificationsAreAcceptedWithoutABody(): void
    {
        $this->enableMcp();
        [, $secret] = $this->makeKey();

        $this->withHeaders(['Authorization' => 'Bearer ' . $secret])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'method' => 'notifications/initialized'])
            ->assertStatus(202);
    }

    public function testAnUnknownSessionMustReinitialize(): void
    {
        $this->enableMcp();
        [, $secret] = $this->makeKey();

        $this->rpc($secret, 'tools/list', [], ['Mcp-Session-Id' => 'no-such-session'])->assertStatus(404);

        $this->assertSame('session_expired', $this->lastLog()->reason);
    }

    public function testToolsListDependsOnTheKeyAccessLevel(): void
    {
        $this->enableMcp();

        [, $write] = $this->makeKey(ApiKey::MCP_WRITE);
        [, $read] = $this->makeKey(ApiKey::MCP_READ);

        $all = collect($this->rpc($write, 'tools/list')->assertOk()->json('result.tools'))->pluck('name');
        $readable = collect($this->rpc($read, 'tools/list')->assertOk()->json('result.tools'))->pluck('name');

        $this->assertTrue($all->contains('create_invoice'));
        $this->assertTrue($readable->contains('list_invoices'));
        $this->assertFalse($readable->contains('create_invoice'));

        // Nothing that deletes or cancels is offered.
        $this->assertEmpty($all->filter(fn ($name) => preg_match('/delete|remove|cancel|destroy/', $name)));

        // Postal label tools follow the postal label setting.
        $this->assertFalse($all->contains('create_postal_labels'));

        $tool = collect($this->rpc($write, 'tools/list')->json('result.tools'))->firstWhere('name', 'create_invoice');
        $this->assertFalse($tool['annotations']['readOnlyHint']);
        $this->assertFalse($tool['annotations']['destructiveHint']);
        $this->assertArrayHasKey('idempotency_key', $tool['inputSchema']['properties']);
    }

    public function testRequestsAreRefusedAndLoggedWhenMcpIsOff(): void
    {
        [$key, $secret] = $this->makeKey();

        $this->rpc($secret, 'tools/list')->assertStatus(403)->assertJsonPath('error.code', -32600);

        $log = $this->lastLog();
        $this->assertSame(McpRequest::STATUS_REJECTED, $log->status);
        $this->assertSame('disabled', $log->reason);
        $this->assertSame($key->id, $log->api_key_id);
        $this->assertSame($this->company->id, $log->company_id);
    }

    public function testKeysWithoutMcpAccessAreRefused(): void
    {
        $this->enableMcp();
        [, $secret] = $this->makeKey(null);

        $this->rpc($secret, 'tools/list')->assertStatus(403);

        $this->assertSame('key_not_allowed', $this->lastLog()->reason);
    }

    public function testAWrongSecretIsRefusedAndLoggedForTheCompanyOfTheKey(): void
    {
        $this->enableMcp();
        [$key, $secret] = $this->makeKey();

        $this->rpc(substr($secret, 0, -4) . 'XXXX', 'tools/list')
            ->assertStatus(401)
            ->assertHeader('WWW-Authenticate');

        $log = $this->lastLog();
        $this->assertSame('unauthenticated', $log->reason);
        $this->assertSame($key->id, $log->api_key_id);
        $this->assertSame($this->company->id, $log->company_id);
        $this->assertNull($log->user_id);

        // No credentials at all: logged without a company.
        $this->flushHeaders()->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])->assertStatus(401);
        $this->assertNull($this->lastLog()->company_id);
    }

    public function testBasicAuthIsNotAccepted(): void
    {
        $this->enableMcp();

        $this->withHeaders(['Authorization' => 'Basic ' . base64_encode('test@company.com:123456')])
            ->postJson('/mcp', ['jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/list'])
            ->assertStatus(401);
    }

    public function testUnknownToolsAndMethodsAreErrors(): void
    {
        $this->enableMcp();
        [, $secret] = $this->makeKey();

        $this->callTool($secret, 'delete_invoice', ['invoice_id' => 1])->assertOk()->assertJsonPath('error.code', -32602);
        $this->assertSame('unknown_tool', $this->lastLog()->reason);

        $this->rpc($secret, 'sampling/createMessage')->assertOk()->assertJsonPath('error.code', -32601);
    }

    public function testAReadOnlyKeyCannotWrite(): void
    {
        $this->enableMcp();
        [, $secret] = $this->makeKey(ApiKey::MCP_READ);

        $this->callTool($secret, 'create_customer', ['name' => 'Blocked'])
            ->assertOk()
            ->assertJsonPath('result.isError', true);

        $log = $this->lastLog();
        $this->assertSame(McpRequest::STATUS_REJECTED, $log->status);
        $this->assertSame('forbidden', $log->reason);
        $this->assertSame('create_customer', $log->tool);
        $this->assertDatabaseMissing('contacts', ['name' => 'Blocked']);
    }

    public function testAToolGroupCanBeSwitchedOff(): void
    {
        $this->enableMcp();
        setting()->set('mcp.group_invoices', '0');
        setting()->save();

        [, $secret] = $this->makeKey();

        $names = collect($this->rpc($secret, 'tools/list')->json('result.tools'))->pluck('name');
        $this->assertFalse($names->contains('list_invoices'));

        $this->callTool($secret, 'list_invoices')->assertJsonPath('result.isError', true);
        $this->assertSame('tool_disabled', $this->lastLog()->reason);
    }

    public function testInvalidArgumentsComeBackAsAToolError(): void
    {
        $this->enableMcp();
        [, $secret] = $this->makeKey();

        $response = $this->callTool($secret, 'create_invoice', ['customer_id' => 'abc']);

        $response->assertOk()->assertJsonPath('result.isError', true);
        $this->assertStringContainsString('lines', $response->json('result.content.0.text'));
        $this->assertSame('validation', $this->lastLog()->reason);
    }

    public function testItCreatesACustomerAnInvoiceAndRecordsAPayment(): void
    {
        $this->enableMcp();
        [, $secret] = $this->makeKey();

        $customer = $this->callTool($secret, 'create_customer', [
            'name' => 'مشتری هوش مصنوعی',
            'phone' => '09120000000',
            'city' => 'تهران',
            'address' => 'خیابان آزادی',
        ])->assertOk()->assertJsonPath('result.isError', false)->json('result.structuredContent');

        $this->assertDatabaseHas('contacts', ['id' => $customer['id'], 'type' => 'customer', 'created_from' => 'core::mcp']);

        $found = $this->callTool($secret, 'search_customers', ['query' => 'هوش'])->json('result.structuredContent.data');
        $this->assertSame($customer['id'], $found[0]['id']);

        $item = Item::factory()->enabled()->create(['sale_price' => 250]);

        $invoice = $this->callTool($secret, 'create_invoice', [
            'customer_id' => $customer['id'],
            'order_number' => 'SHOP-1001',
            'lines' => [
                ['item_id' => $item->id, 'quantity' => 2],
                ['name' => 'ارسال', 'price' => 100],
            ],
            'idempotency_key' => 'order-1001',
        ])->assertOk()->assertJsonPath('result.isError', false)->json('result.structuredContent');

        $this->assertSame('draft', $invoice['status']);
        $this->assertEquals(600, $invoice['total']['amount']);
        $this->assertCount(2, $invoice['lines']);
        $this->assertStringContainsString('/signed/invoices/' . $invoice['id'] . '/pdf', $invoice['pdf_url']);

        $log = $this->lastLog();
        $this->assertSame('create_invoice', $log->tool);
        $this->assertSame(Document::class, $log->subject_type);
        $this->assertSame($invoice['id'], (int) $log->subject_id);

        // A retry with the same idempotency key does not create a second invoice.
        $again = $this->callTool($secret, 'create_invoice', [
            'customer_id' => $customer['id'],
            'lines' => [['name' => 'other', 'price' => 1]],
            'idempotency_key' => 'order-1001',
        ])->json('result.structuredContent');

        $this->assertSame($invoice['id'], $again['id']);
        $this->assertSame(1, Document::invoice()->count());
        $this->assertSame('replayed', $this->lastLog()->reason);

        $this->callTool($secret, 'mark_invoice_sent', ['invoice_id' => $invoice['id']])
            ->assertJsonPath('result.structuredContent.status', 'sent');

        $this->callTool($secret, 'mark_invoice_sent', ['invoice_id' => $invoice['id']])
            ->assertJsonPath('result.isError', true);
        $this->assertSame('invalid_state', $this->lastLog()->reason);

        // More than the balance is refused.
        $this->callTool($secret, 'record_invoice_payment', ['invoice_id' => $invoice['id'], 'amount' => 1000])
            ->assertJsonPath('result.isError', true);

        $this->callTool($secret, 'record_invoice_payment', ['invoice_id' => $invoice['id'], 'amount' => 200])
            ->assertJsonPath('result.isError', false)
            ->assertJsonPath('result.structuredContent.invoice.status', 'partial');

        $this->callTool($secret, 'record_invoice_payment', ['invoice_id' => $invoice['id']])
            ->assertJsonPath('result.structuredContent.invoice.status', 'paid');

        $detail = $this->callTool($secret, 'get_invoice', ['number' => $invoice['number']])->json('result.structuredContent');
        $this->assertCount(2, $detail['payments']);
        $this->assertEquals(0, $detail['balance']['amount']);

        $summary = $this->callTool($secret, 'get_financial_summary')->assertJsonPath('result.isError', false)->json('result.structuredContent');
        $this->assertEquals(600, collect($summary['by_currency'])->firstWhere('currency', $invoice['total']['currency'])['income']['amount']);
    }

    public function testTheSignedPdfLinkWorksWithoutLoggingIn(): void
    {
        $this->enableMcp();
        [, $secret] = $this->makeKey();

        $invoice = Document::factory()->invoice()->create();

        $url = $this->callTool($secret, 'get_invoice', ['invoice_id' => $invoice->id])->json('result.structuredContent.pdf_url');

        $this->get($url)->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function testPostalLabelsAreCreatedWhenEnabled(): void
    {
        $this->enableMcp();
        setting()->set('postal_label.enabled', '1');
        setting()->save();

        [, $secret] = $this->makeKey();

        $customers = Contact::factory()->customer()->enabled()->count(2)->create(['city' => 'شیراز']);

        $result = $this->callTool($secret, 'create_postal_labels', [
            'customer_ids' => $customers->pluck('id')->all(),
            'receiver' => ['name' => 'گیرنده', 'city' => 'قم'],
            'template' => 'grid',
        ])->assertJsonPath('result.isError', false)->json('result.structuredContent');

        $this->assertCount(3, $result['labels']);
        $this->assertSame(3, PostalLabel::count());

        $this->get($result['pdf_url'])->assertOk()->assertHeader('Content-Type', 'application/pdf');

        // The ids are covered by the signature: another set of ids is refused.
        $tampered = preg_replace('#/postal-labels/[0-9,]+/#', '/postal-labels/1,2,3,4/', $result['pdf_url']);
        $this->assertNotSame($result['pdf_url'], $tampered);
        $this->get($tampered)->assertStatus(403);

        $this->assertSame(3, $this->callTool($secret, 'list_postal_labels')->json('result.structuredContent.pagination.total'));
    }

    public function testTheUsersPermissionsStillApply(): void
    {
        $this->enableMcp();

        $user = user_model_class()::create([
            'name' => 'Limited', 'email' => 'limited@company.com', 'password' => 'Secret-123456', 'locale' => 'en-GB', 'enabled' => 1,
        ]);
        $user->companies()->attach($this->company->id);
        $user->roles()->attach(role_model_class()::where('name', 'accountant')->first()->id);

        [, $secret] = $this->makeKey(ApiKey::MCP_WRITE, ['user_id' => $user->id]);

        $names = collect($this->rpc($secret, 'tools/list')->assertOk()->json('result.tools'))->pluck('name');

        // An accountant reads invoices but may not create them, whatever the key allows.
        $this->assertTrue($names->contains('list_invoices'));
        $this->assertFalse($names->contains('create_invoice'));

        $this->callTool($secret, 'create_invoice', ['customer_id' => 1, 'lines' => [['name' => 'x', 'price' => 1]]])
            ->assertJsonPath('result.isError', true);
        $this->assertSame('forbidden', $this->lastLog()->reason);
    }

    public function testResourcesAndPrompts(): void
    {
        $this->enableMcp();
        [, $secret] = $this->makeKey(ApiKey::MCP_READ);

        $this->rpc($secret, 'resources/list')->assertJsonPath('result.resources.0.uri', 'akaunting://company');

        $text = $this->rpc($secret, 'resources/read', ['uri' => 'akaunting://company'])->json('result.contents.0.text');
        $this->assertSame($this->company->id, json_decode($text, true)['id']);

        $this->rpc($secret, 'prompts/get', ['name' => 'invoice_from_order', 'arguments' => ['order' => '2 x book']])
            ->assertJsonPath('result.messages.0.role', 'user');
    }

    public function testTheKeyCannotReachAnotherCompany(): void
    {
        $this->enableMcp();
        [, $secret] = $this->makeKey();

        $this->rpc($secret, 'tools/list', [], ['X-Company' => '999'])->assertStatus(403);

        $this->assertSame(McpRequest::STATUS_REJECTED, $this->lastLog()->status);
    }
}
