<?php

namespace Modules\SmsNotifications\Tests\Feature;

use App\Events\Document\DocumentMarkedSent;
use App\Events\Document\DocumentSent;
use App\Events\Document\PaymentReceived;
use App\Jobs\Auth\CreateUser;
use App\Jobs\Common\CreateCompany;
use App\Jobs\Document\CreateDocument;
use App\Models\Common\Contact;
use App\Models\Common\Item;
use App\Models\Document\Document;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\SmsNotifications\Models\Message;
use Modules\SmsNotifications\Support\SmsSettings;
use Tests\Feature\FeatureTestCase;

/**
 * Outbox, listeners, settings and screens against a faked Kavenegar (no real SMS is sent).
 */
class SmsNotificationsTest extends FeatureTestCase
{
    protected const KEY = 'unit-key-0123456789abcdef';

    protected const SEND = 'api.kavenegar.com/v1/unit-key-0123456789abcdef/sms/send.json';

    protected const STATUS = 'api.kavenegar.com/v1/unit-key-0123456789abcdef/sms/status.json*';

    protected const LOCALID = 'api.kavenegar.com/v1/unit-key-0123456789abcdef/sms/statuslocalmessageid.json*';

    protected function setUp(): void
    {
        parent::setUp();

        Http::preventStrayRequests();
    }

    // ------------------------------------------------------------------ helpers

    /** Settings on the settings page; events and texts on the templates page. */
    protected function configure(array $overrides = []): void
    {
        $texts = array_intersect_key($overrides, ['events' => 1, 'templates' => 1, 'patterns' => 1]);

        $this->loginAs()
            ->post(route('sms-notifications.settings.update'), array_replace_recursive([
                'enabled' => '1',
                'provider' => 'kavenegar',
                'mode' => 'live',
                'api_key' => self::KEY,
                'sender' => '۱۰۰۰۴۳۴۶',
            ], array_diff_key($overrides, $texts)))
            ->assertRedirect(route('sms-notifications.settings.edit'));

        $this->loginAs()
            ->post(route('sms-notifications.templates.update'), array_replace_recursive([
                'events' => array_fill_keys(SmsSettings::EVENTS, '1'),
                'templates' => [
                    'invoice_sent' => 'فاکتور {invoice_number} به مبلغ {amount}: {link}',
                    'payment_received' => 'پرداخت {paid_amount} برای {invoice_number} ثبت شد',
                    'payment_request_submitted' => 'درخواست {method} {request_amount} برای {invoice_number} ثبت شد',
                    'payment_request_approved' => 'پرداخت {method} {request_amount} برای {invoice_number} تأیید شد',
                    'payment_request_rejected' => 'درخواست {method} برای {invoice_number} رد شد: {reason}',
                    'invoice_cancelled' => 'فاکتور {invoice_number} لغو شد',
                ],
            ], $texts))
            ->assertRedirect(route('sms-notifications.templates.edit'));

        auth()->logout();
    }

    protected function customer(string $phone = '۰۹۱۲ ۱۲۳ ۴۵۶۷'): Contact
    {
        return Contact::factory()->customer()->enabled()->create(['phone' => $phone]);
    }

    protected function invoice(Contact $contact, bool $sent = false): Document
    {
        $item = Item::factory()->enabled()->create();

        $raw = Document::factory()->invoice()->raw([
            'contact_id' => $contact->id,
            'contact_name' => $contact->name,
            'contact_email' => $contact->email,
            'contact_phone' => $contact->phone,
            'currency_code' => default_currency(),
            'currency_rate' => 1,
            'status' => 'draft',
            'items' => [[
                'type' => Document::INVOICE_TYPE,
                'item_id' => $item->id,
                'name' => $item->name,
                'quantity' => '1',
                'price' => 1500,
                'currency' => default_currency(),
                'tax_ids' => [],
            ]],
        ]);

        $invoice = $this->dispatch(new CreateDocument($raw));

        if ($sent) {
            event(new DocumentMarkedSent($invoice));
        }

        return $invoice->fresh();
    }

    protected function pay(Document $invoice, float $amount): void
    {
        event(new PaymentReceived($invoice->fresh(), [
            'type' => 'income',
            'amount' => $amount,
            'currency_code' => $invoice->currency_code,
            'currency_rate' => 1,
            'paid_at' => now()->toDateTimeString(),
            'account_id' => setting('default.account'),
            'payment_method' => 'offline-payments.cash.1',
        ]));
    }

    protected static function accepted(int $messageid = 8792343, int $status = 1): array
    {
        return ['return' => ['status' => 200, 'message' => 'تایید شد'], 'entries' => [['messageid' => $messageid, 'status' => $status, 'cost' => 120, 'receptor' => '09121234567']]];
    }

    /** localid of every send attempt, including those whose fake threw (Http::recorded() skips those). */
    protected array $attempted = [];

    protected function sendRequests(): array
    {
        return array_values(array_filter(Http::recorded()->all(), fn ($pair) => str_contains($pair[0]->url(), '/sms/send.json')));
    }

    protected function failingThenAccepted(int $failures, ?int $messageid = null): \Closure
    {
        return function (Request $request) use ($failures, $messageid) {
            $this->attempted[] = $request['localid'];

            if (count($this->attempted) <= $failures) {
                throw new ConnectionException('cURL error 28: Operation timed out for https://' . self::SEND);
            }

            return Http::response(self::accepted($messageid ?? 8792343));
        };
    }

    /** An enabled accountant: an admin-panel user without any SMS permission. */
    protected function readOnlyUser()
    {
        $user = $this->dispatch(new CreateUser(array_merge(user_model_class()::factory()->enabled()->raw(), [
            'roles' => (string) role_model_class()::where('name', 'accountant')->value('id'),
            'companies' => [company_id()],
        ])));

        // An invited user stays disabled until the invitation is accepted, and disabled users are
        // sent to the login page on every route, which would hide the permission check.
        DB::table('users')->where('id', $user->id)->update(['enabled' => 1]);

        return $user->fresh();
    }

    // ------------------------------------------------------------------ installation

    public function testCompaniesGetTheModuleInstalledWithSmsSwitchedOff(): void
    {
        $aliases = DB::table('modules')->where('company_id', company_id())->pluck('enabled', 'alias')->all();
        $this->assertArrayHasKey('sms-notifications', $aliases, 'modules: ' . json_encode($aliases));

        $fresh = $this->dispatch(new CreateCompany([
            'name' => 'Fresh', 'email' => 'fresh@example.test', 'currency' => 'IRR', 'locale' => 'fa-IR', 'enabled' => '1',
        ]));

        $row = DB::table('modules')->where('company_id', $fresh->id)->where('alias', 'sms-notifications')->first();
        $this->assertNotNull($row, 'modules: ' . json_encode(DB::table('modules')->where('company_id', $fresh->id)->pluck('alias')));
        $this->assertSame(1, (int) $row->enabled);

        $fresh->makeCurrent();
        $this->assertFalse(SmsSettings::current()->enabled());
        $this->assertTrue(role_model_class()::where('name', 'admin')->first()->hasPermission('update-sms-notifications-settings'));
    }

    // ------------------------------------------------------------------ settings and secrets

    public function testApiKeyIsEncryptedAtRestAndNeverShown(): void
    {
        $this->configure();

        $raw = DB::table('settings')->where('company_id', company_id())->where('key', 'sms-notifications.api_key')->value('value');

        $this->assertNotEmpty($raw);
        $this->assertStringNotContainsString(self::KEY, $raw);
        $this->assertSame(self::KEY, Crypt::decryptString($raw));
        $this->assertSame('10004346', setting('sms-notifications.sender'));

        $this->loginAs()
            ->get(route('sms-notifications.settings.edit'))
            ->assertOk()
            ->assertDontSee(self::KEY, false)
            ->assertSee('••••••••cdef', false);

        // A rejected form keeps neither the new key in the session nor the stored one on the page.
        $this->withExceptionHandling();
        $this->loginAs()
            ->post(route('sms-notifications.settings.update'), [
                'enabled' => '1', 'provider' => 'kavenegar', 'api_key' => 'another-secret-key-XYZ', 'sender' => 'abc',
            ])
            ->assertSessionHasErrors('sender');

        $this->assertNull(session()->getOldInput('api_key'));
        $this->assertSame(self::KEY, SmsSettings::current()->credentials()->apiKey());

        // Leaving the key empty keeps the stored key.
        $this->configure(['api_key' => '']);
        $this->assertSame(self::KEY, SmsSettings::current()->credentials()->apiKey());
    }

    public function testSendingModeIsCompanyScopedAndMockRequiresAConfiguredTestService(): void
    {
        config(['sms-notifications.kavenegar.test_api' => 'http://mock:8090']);

        $this->configure(['mode' => 'mock']);
        $this->assertSame(SmsSettings::MODE_MOCK, SmsSettings::current()->mode());

        $alpha = company_id();
        $beta = $this->dispatch(new CreateCompany([
            'name' => 'Mode Beta', 'email' => 'mode-beta@example.test', 'currency' => 'IRR', 'locale' => 'fa-IR', 'enabled' => '1',
        ]));
        $this->user->companies()->attach($beta->id);
        $beta->makeCurrent();
        setting()->set('wizard.completed', 1);
        setting()->save();

        $this->configure(['enabled' => '0', 'mode' => 'live', 'api_key' => '']);
        $this->assertSame(SmsSettings::MODE_LIVE, SmsSettings::current()->mode());

        company($alpha)->makeCurrent();
        $this->assertSame(SmsSettings::MODE_MOCK, SmsSettings::current()->mode());

        $this->loginAs()
            ->get(route('sms-notifications.settings.edit'))
            ->assertOk()
            ->assertSee('data-testid="sms-mode"', false)
            ->assertSee(trans('sms-notifications::general.settings.current_mode_mock'));

        $this->configure(['mode' => 'live', 'api_key' => '']);
        $this->assertSame(SmsSettings::MODE_LIVE, SmsSettings::current()->mode());

        config(['sms-notifications.kavenegar.test_api' => null]);
        $this->withExceptionHandling();

        $this->loginAs()
            ->post(route('sms-notifications.settings.update'), [
                'enabled' => '1',
                'mode' => 'mock',
                'api_key' => '',
                'sender' => '',
                'events' => ['invoice_sent' => '1', 'payment_received' => '1'],
                'templates' => ['invoice_sent' => 'a', 'payment_received' => 'b'],
            ])
            ->assertSessionHasErrors('mode');

        $this->assertSame(SmsSettings::MODE_LIVE, SmsSettings::current()->mode());
    }

    public function testEnablingWithoutAnyKeyIsRefused(): void
    {
        $this->loginAs()
            ->post(route('sms-notifications.settings.update'), [
                'enabled' => '1', 'api_key' => '', 'events' => ['invoice_sent' => '1', 'payment_received' => '1'],
                'templates' => ['invoice_sent' => 'a', 'payment_received' => 'b'],
            ])
            ->assertRedirect(route('sms-notifications.settings.edit'))
            ->assertSessionHasErrors('api_key');

        $this->assertFalse(SmsSettings::current()->enabled());
    }

    public function testUsersWithoutUpdatePermissionCannotChangeSettingsSendOrRetry(): void
    {
        $this->configure();

        Http::fake([self::SEND => Http::response(['return' => ['status' => 418, 'message' => 'x'], 'entries' => null], 418)]);
        $this->invoice($this->customer(), true);
        $message = Message::first();
        $this->assertSame(Message::REFUSED, $message->status);

        $user = $this->readOnlyUser();
        $this->assertTrue((bool) $user->enabled);
        $this->assertFalse($user->can('update-sms-notifications-settings'));

        // Read permission on pages comes from the controller's automatic permission middleware, which the
        // application skips in console processes (and so under PHPUnit); it is checked in the browser suite.
        // The actions below carry their own checks (form requests, explicit middleware) and are enforced here.
        $this->withExceptionHandling();

        $this->loginAs($user)->post(route('sms-notifications.settings.update'), ['enabled' => '0'])->assertForbidden();
        $this->loginAs($user)->post(route('sms-notifications.settings.test'), ['receptor' => '09121234567'])->assertForbidden();
        $this->loginAs($user)->patch(route('sms-notifications.messages.retry', $message->id))->assertForbidden();
        $this->loginAs($user)->patch(route('sms-notifications.messages.refresh', $message->id))->assertForbidden();

        $this->assertCount(1, $this->sendRequests());
        $this->assertSame(Message::REFUSED, $message->fresh()->status);
        $this->assertTrue(SmsSettings::current()->enabled());
    }

    // ------------------------------------------------------------------ events

    public function testMarkingAndEmailingAnInvoiceTextsTheCustomerOnce(): void
    {
        $this->configure();

        Http::fake([self::SEND => Http::response(self::accepted())]);

        $invoice = $this->invoice($this->customer());

        // A draft is sent only after its payment options are decided.
        $invoice->payment_options = [];
        $invoice->save();

        $this->loginAs()->get(route('invoices.sent', $invoice->id))->assertRedirect();
        $this->loginAs()->get(route('invoices.sent', $invoice->id))->assertRedirect();
        event(new DocumentSent($invoice->fresh()));

        $messages = Message::all();
        $this->assertCount(1, $messages);

        $message = $messages->first();
        $this->assertSame(Message::EVENT_INVOICE_SENT, $message->event);
        $this->assertSame(Message::SENT, $message->status);
        $this->assertSame('09121234567', $message->receptor);
        $this->assertSame('8792343', $message->provider_message_id);
        $this->assertSame(1, $message->attempts);

        $this->assertCount(1, $this->sendRequests());
        Http::assertSent(function (Request $request) use ($message, $invoice) {
            return str_contains($request->url(), '/sms/send.json')
                && $request['receptor'] === '09121234567'
                && $request['localid'] === (string) $message->id
                && $request['sender'] === '10004346'
                && str_contains($request['message'], $invoice->document_number)
                && str_contains($request['message'], 'signature=');
        });

        $this->assertSame('sent', $invoice->fresh()->status);
    }

    public function testEveryRecordedPaymentTextsTheCustomer(): void
    {
        $this->configure();

        $ids = 0;
        Http::fake([self::SEND => function () use (&$ids) {
            return Http::response(self::accepted(1000 + ++$ids));
        }]);

        $invoice = $this->invoice($this->customer(), true);

        $this->pay($invoice, 500);
        $this->pay($invoice, 1000);

        $payments = Message::where('event', Message::EVENT_PAYMENT_RECEIVED)->orderBy('id')->get();

        $this->assertCount(2, $payments);
        $this->assertNotSame($payments[0]->transaction_id, $payments[1]->transaction_id);
        $this->assertSame([Message::SENT, Message::SENT], $payments->pluck('status')->all());
        $this->assertStringContainsString($invoice->document_number, $payments[0]->message);
        $this->assertStringContainsString(money(500, $invoice->currency_code)->format(), $payments[0]->message);
        $this->assertCount(3, $this->sendRequests());
    }

    public function testTemplatesPageListsEveryAutomaticSmsAndSavesItsText(): void
    {
        $this->configure();

        $page = $this->loginAs()->get(route('sms-notifications.templates.edit'))->assertOk()->getContent();

        foreach (SmsSettings::EVENTS as $event) {
            $this->assertStringContainsString('data-testid="template-' . $event . '"', $page);
        }

        $this->configure(['templates' => ['invoice_cancelled' => 'لغو {invoice_number} توسط {company}'], 'events' => ['payment_request_rejected' => '0']]);

        $this->assertSame('لغو {invoice_number} توسط {company}', SmsSettings::current()->template('invoice_cancelled'));
        $this->assertFalse(SmsSettings::current()->eventEnabled('payment_request_rejected'));

        $this->withExceptionHandling();
        $this->loginAs()
            ->post(route('sms-notifications.templates.update'), [
                'events' => array_fill_keys(SmsSettings::EVENTS, '1'),
                'templates' => array_merge(array_fill_keys(SmsSettings::EVENTS, 'x'), ['invoice_sent' => '']),
            ])
            ->assertSessionHasErrors('templates.invoice_sent');
    }

    public function testEachServiceKeepsItsOwnKeyAndIppanelNeedsASender(): void
    {
        $this->configure();

        $this->withExceptionHandling();
        $this->loginAs()
            ->post(route('sms-notifications.settings.update'), [
                'enabled' => '1', 'provider' => 'ippanel', 'mode' => 'live', 'ippanel_api_key' => 'ippanel-key-0123456789', 'sender' => '',
            ])
            ->assertSessionHasErrors('sender');

        $this->configure(['provider' => 'ippanel', 'api_key' => '', 'ippanel_api_key' => 'ippanel-key-0123456789', 'sender' => '+983000505']);

        $settings = SmsSettings::current();
        $this->assertSame('ippanel', $settings->provider());
        $this->assertSame('ippanel-key-0123456789', $settings->credentials()->apiKey());
        // Kavenegar's key is kept for when the service is switched back.
        $this->assertSame(self::KEY, $settings->credentials('kavenegar')->apiKey());

        // Messages go through the selected service.
        Http::fake(['api2.ippanel.com/*' => Http::response(['status' => 'OK', 'code' => 200, 'errorMessage' => '', 'data' => ['message_id' => 5551]])]);
        $this->invoice($this->customer(), true);

        $message = Message::where('event', Message::EVENT_INVOICE_SENT)->firstOrFail();
        $this->assertSame('ippanel', $message->provider);
        $this->assertSame(Message::SENT, $message->fresh()->status);
        Http::assertSent(fn (Request $request) => $request->hasHeader('apikey', 'ippanel-key-0123456789') && $request['recipient'] === ['989121234567']);
    }

    public function testIppanelPatternCarriesThePlaceholdersOfTheText(): void
    {
        $this->configure([
            'provider' => 'ippanel', 'api_key' => '', 'ippanel_api_key' => 'ippanel-key-0123456789', 'sender' => '+983000505',
            'templates' => ['invoice_sent' => '{customer} عزیز، فاکتور {invoice_number}: {link}'],
            'patterns' => ['invoice_sent' => 'inv5ent01'],
        ]);

        $this->assertSame('inv5ent01', SmsSettings::current()->patternCode('invoice_sent'));
        $this->assertNull(SmsSettings::current()->patternCode('payment_received'));

        Http::fake(['api2.ippanel.com/api/v1/sms/pattern/normal/send' => Http::response(['status' => 'OK', 'code' => 200, 'errorMessage' => '', 'data' => ['message_id' => 777]])]);

        $invoice = $this->invoice($this->customer(), true);

        $message = Message::where('event', Message::EVENT_INVOICE_SENT)->firstOrFail()->fresh();
        $this->assertSame('inv5ent01', $message->pattern_code);
        $this->assertSame(['customer', 'invoice_number', 'link'], array_keys($message->pattern_values));
        $this->assertSame($invoice->document_number, $message->pattern_values['invoice_number']);
        // The rendered text is still logged for the messages page.
        $this->assertStringContainsString($invoice->document_number, $message->message);
        $this->assertSame(Message::SENT, $message->status);

        Http::assertSent(fn (Request $request) => $request['code'] === 'inv5ent01'
            && $request['variable']['invoice_number'] === $invoice->document_number
            && ! array_key_exists('amount', $request['variable']));

        // Switched back to Kavenegar, the same event goes out as text: patterns are IPPanel's.
        Http::fake([self::SEND => Http::response(self::accepted())]);
        $this->configure(['provider' => 'kavenegar', 'patterns' => ['invoice_sent' => 'inv5ent01']]);
        $this->assertNull(SmsSettings::current()->patternCode('invoice_sent'));

        $this->invoice($this->customer(), true);
        $this->assertNull(Message::where('event', Message::EVENT_INVOICE_SENT)->latest('id')->first()->pattern_code);

        // Codes are letters, digits, - and _ only.
        $this->withExceptionHandling();
        $this->loginAs()->post(route('sms-notifications.templates.update'), [
            'events' => array_fill_keys(SmsSettings::EVENTS, '1'),
            'templates' => array_fill_keys(SmsSettings::EVENTS, 'x'),
            'patterns' => ['invoice_sent' => 'bad code!'],
        ])->assertSessionHasErrors('patterns.invoice_sent');
    }

    public function testPaymentRequestsTextTheCustomerAtEachStageOnce(): void
    {
        Http::fake([self::SEND => Http::response(self::accepted())]);
        $this->configure();

        $invoice = $this->invoice($this->customer(), true);

        // Submitted (raised by the invoice link or the card-to-card module).
        $submitted = new \App\Events\Document\PaymentRequestUpdated($invoice, 'submitted', 'bank_transfer', '1500', $invoice->currency_code, 'request:900');
        event($submitted);
        event($submitted);

        $sent = Message::where('event', Message::EVENT_PAYMENT_REQUEST_SUBMITTED)->get();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString(trans('invoice_payments.options.bank_transfer'), $sent[0]->message);
        $this->assertStringContainsString($invoice->document_number, $sent[0]->message);

        // Approval books the payment and texts "approved" instead of the generic "payment received".
        $request = \App\Models\Document\PaymentRequest::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'company_id' => company_id(), 'document_id' => $invoice->id,
            'contact_id' => $invoice->contact_id, 'option' => 'bank_transfer', 'payment_method' => 'offline-payments.bank_transfer.2',
            'status' => 'pending', 'amount' => 500, 'currency_code' => $invoice->currency_code, 'details' => [], 'origin' => 'signed',
        ]);

        $this->loginAs();
        $this->assertNull(app(\App\Utilities\PaymentRequests::class)->approve($request, (int) setting('default.account')));

        $this->assertSame(1, Message::where('event', Message::EVENT_PAYMENT_REQUEST_APPROVED)->count());
        $this->assertSame(0, Message::where('event', Message::EVENT_PAYMENT_RECEIVED)->count());

        // Rejection carries the reason.
        $second = \App\Models\Document\PaymentRequest::create([
            'uuid' => (string) \Illuminate\Support\Str::uuid(), 'company_id' => company_id(), 'document_id' => $invoice->id,
            'contact_id' => $invoice->contact_id, 'option' => 'cheque', 'payment_method' => 'offline-payments.cheque.9',
            'status' => 'pending', 'amount' => 500, 'currency_code' => $invoice->currency_code, 'details' => [], 'origin' => 'signed',
        ]);
        $this->assertNull(app(\App\Utilities\PaymentRequests::class)->reject($second, 'چک برگشتی است'));

        $rejected = Message::where('event', Message::EVENT_PAYMENT_REQUEST_REJECTED)->firstOrFail();
        $this->assertStringContainsString('چک برگشتی است', $rejected->message);

        // A payment recorded by hand still gets the usual "payment received" message.
        $this->pay($invoice, 100);
        $this->assertSame(1, Message::where('event', Message::EVENT_PAYMENT_RECEIVED)->count());
    }

    public function testCancellingASentInvoiceTextsTheCustomerButADraftStaysSilent(): void
    {
        Http::fake([self::SEND => Http::response(self::accepted())]);
        $this->configure();

        $draft = $this->invoice($this->customer());
        event(new \App\Events\Document\DocumentCancelled($draft));
        $this->assertSame(0, Message::where('event', Message::EVENT_INVOICE_CANCELLED)->count());

        $sent = $this->invoice($this->customer(), true);
        event(new \App\Events\Document\DocumentCancelled($sent));

        $message = Message::where('event', Message::EVENT_INVOICE_CANCELLED)->firstOrFail();
        $this->assertSame($sent->id, $message->document_id);
        $this->assertStringContainsString($sent->document_number, $message->message);
    }

    public function testNothingIsQueuedWhenSmsOrTheEventIsOffOrTheModuleIsDisabled(): void
    {
        Http::fake();

        $customer = $this->customer();

        $this->configure(['enabled' => '0']);
        $this->invoice($customer, true);
        $this->assertSame(0, Message::count(), 'SMS switched off');

        $this->configure(['events' => ['invoice_sent' => '0']]);
        $this->invoice($customer, true);
        $this->assertSame(0, Message::count(), 'invoice event switched off');

        // What disabling the module changes (module:disable), read the same way in web and console processes.
        $this->configure();
        DB::table('modules')->where('company_id', company_id())->where('alias', 'sms-notifications')->update(['enabled' => 0]);
        $this->invoice($customer, true);
        $this->assertSame(0, Message::count(), 'module disabled');

        // Enabled again: the next invoice is texted, and the outbox kept nothing from the disabled period.
        DB::table('modules')->where('company_id', company_id())->where('alias', 'sms-notifications')->update(['enabled' => 1]);
        Http::fake([self::SEND => Http::response(self::accepted())]);
        $this->invoice($customer, true);
        $this->assertSame(1, Message::count(), 'module enabled again');
    }

    public function testPaidOrCancelledInvoicesAreNotAnnounced(): void
    {
        $this->configure();
        Http::fake();

        $paid = $this->invoice($this->customer());
        $paid->forceFill(['status' => 'paid'])->save();
        event(new DocumentSent($paid->fresh()));

        // Core's MarkDocumentSent listener runs first and turns a cancelled invoice that is (re)sent into
        // "sent", so a cancelled invoice cannot reach the outbox through the events; the rule is checked directly.
        $cancelled = $this->invoice($this->customer());
        $cancelled->forceFill(['status' => 'cancelled'])->save();
        $this->assertNull(app(\Modules\SmsNotifications\Services\Outbox::class)->queueInvoiceSent($cancelled->fresh()));

        $this->assertSame(0, Message::count());
        Http::assertNothingSent();
    }

    public function testCustomerWithoutAMobileNumberIsSkippedWithoutARequest(): void
    {
        $this->configure();
        Http::fake();

        $this->invoice($this->customer('02112345678'), true);

        $message = Message::sole();
        $this->assertSame(Message::SKIPPED, $message->status);
        $this->assertSame('invalid_receptor', $message->skip_reason);
        Http::assertNothingSent();
    }

    public function testAnSmsFailureDoesNotStopTheInvoiceFromBeingSent(): void
    {
        $this->configure();

        // The provider registry itself fails.
        $this->app->instance(\Modules\SmsNotifications\Drivers\ProviderRegistry::class, new class extends \Modules\SmsNotifications\Drivers\ProviderRegistry {
            public function has(string $code): bool
            {
                throw new \RuntimeException('registry broken');
            }
        });

        $invoice = $this->invoice($this->customer());

        // A draft is sent only after its payment options are decided.
        $invoice->payment_options = [];
        $invoice->save();

        $this->loginAs()->get(route('invoices.sent', $invoice->id))->assertRedirect();

        $this->assertSame('sent', $invoice->fresh()->status);
    }

    // ------------------------------------------------------------------ outcomes

    public function testRefusedMessageKeepsTheCodeAndCanBeRetriedWithTheSameLocalId(): void
    {
        $this->configure();

        Http::fake([self::SEND => Http::sequence()
            ->push(['return' => ['status' => 418, 'message' => 'اعتبار کافی نیست'], 'entries' => null], 418)
            ->push(self::accepted(555))]);

        $this->invoice($this->customer(), true);

        $message = Message::sole();
        $this->assertSame(Message::REFUSED, $message->status);
        $this->assertSame(418, $message->last_code);
        $this->assertSame('api_418', $message->last_error);

        $this->loginAs()
            ->get(route('sms-notifications.messages.index'))
            ->assertOk()
            ->assertSee(trans('sms-notifications::general.errors.api_418'))
            ->assertSee(route('sms-notifications.messages.retry', $message->id), false)
            ->assertDontSee('09121234567');

        $this->loginAs()->patch(route('sms-notifications.messages.retry', $message->id))->assertRedirect(route('sms-notifications.messages.index'));

        $this->assertSame(Message::SENT, $message->fresh()->status);
        $this->assertSame(2, $message->fresh()->attempts);

        $local_ids = array_map(fn ($pair) => $pair[0]['localid'], $this->sendRequests());
        $this->assertSame([(string) $message->id, (string) $message->id], $local_ids);

        // A sent message cannot be retried.
        $this->loginAs()->patch(route('sms-notifications.messages.retry', $message->id));
        $this->assertCount(2, $this->sendRequests());
    }

    public function testLostResponseIsResolvedByLocalIdWithoutASecondSend(): void
    {
        $this->configure();

        Http::fake([
            self::SEND => $this->failingThenAccepted(PHP_INT_MAX),
            self::LOCALID => function (Request $request) {
                return Http::response(['return' => ['status' => 200, 'message' => 'ok'], 'entries' => [
                    ['messageid' => 999, 'localid' => $request->data()['localid'], 'status' => 10, 'statustext' => 'رسیده به گیرنده'],
                ]]);
            },
        ]);

        $this->invoice($this->customer(), true);

        $message = Message::sole();
        $this->assertSame(Message::UNKNOWN, $message->status);
        $this->assertSame('connection', $message->last_error);
        $this->assertStringNotContainsString(self::KEY, json_encode($message->getAttributes()));

        // Too early to ask: the provider may not have registered the message yet.
        $this->loginAs()->patch(route('sms-notifications.messages.refresh', $message->id));
        $this->assertSame(Message::UNKNOWN, $message->fresh()->status);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'statuslocalmessageid'));

        $this->travel(2)->minutes();

        $this->loginAs()->patch(route('sms-notifications.messages.refresh', $message->id))->assertRedirect();

        $message->refresh();
        $this->assertSame(Message::DELIVERED, $message->status);
        $this->assertSame('999', $message->provider_message_id);
        $this->assertSame(10, $message->provider_status);
        $this->assertSame([(string) $message->id], $this->attempted);
    }

    public function testSendTheProviderNeverReceivedIsSentAgainWithTheSameLocalId(): void
    {
        $this->configure();

        Http::fake([
            self::SEND => $this->failingThenAccepted(1, 777),
            self::LOCALID => fn (Request $request) => Http::response(['return' => ['status' => 200, 'message' => 'ok'], 'entries' => [
                ['messageid' => (int) $request->data()['localid'], 'localid' => $request->data()['localid'], 'status' => 100, 'statustext' => 'نامعتبر'],
            ]]),
        ]);

        $this->invoice($this->customer(), true);
        $message = Message::sole();
        $this->assertSame(Message::UNKNOWN, $message->status);

        $this->travel(2)->minutes();
        $this->loginAs()->patch(route('sms-notifications.messages.refresh', $message->id));

        $message->refresh();
        $this->assertSame(Message::SENT, $message->status);
        $this->assertSame('777', $message->provider_message_id);
        $this->assertSame(2, $message->attempts);
        $this->assertSame([(string) $message->id, (string) $message->id], $this->attempted);
    }

    public function testUnknownSendOutsideTheLookbackNeedsReviewWithoutAnyRequest(): void
    {
        $this->configure();

        Http::fake([self::SEND => $this->failingThenAccepted(PHP_INT_MAX), self::LOCALID => Http::response([])]);

        $this->invoice($this->customer(), true);
        $message = Message::sole();

        $this->travel(13)->hours();
        $this->loginAs()->patch(route('sms-notifications.messages.refresh', $message->id));

        $this->assertSame(Message::NEEDS_REVIEW, $message->fresh()->status);
        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), 'statuslocalmessageid'));
        $this->assertCount(1, $this->attempted);
    }

    public function testReconcileCommandUpdatesDeliveryAndPrintsNoPersonalData(): void
    {
        $this->configure();

        Http::fake([
            self::SEND => Http::response(self::accepted(4242, 1)),
            self::STATUS => Http::response(['return' => ['status' => 200, 'message' => 'ok'], 'entries' => [['messageid' => 4242, 'status' => 11, 'statustext' => 'نرسیده به گیرنده']]]),
        ]);

        $this->invoice($this->customer(), true);

        $this->assertSame(Message::SENT, Message::sole()->status);

        // Artisan::output() stays empty under the test console, so the output is checked on the pending command.
        $this->artisan('sms-notifications:reconcile', ['--company' => company_id()])
            ->expectsOutputToContain('sent -> undelivered')
            ->doesntExpectOutputToContain('0912')
            ->doesntExpectOutputToContain(self::KEY)
            ->assertExitCode(0);

        $this->assertSame(Message::UNDELIVERED, Message::sole()->status);
    }

    // ------------------------------------------------------------------ test message

    public function testTestMessageNormalisesTheNumberAndReportsTheResult(): void
    {
        $this->withExceptionHandling();

        $this->loginAs()
            ->post(route('sms-notifications.settings.test'), ['receptor' => '09121234567'])
            ->assertRedirect(route('sms-notifications.settings.edit'))
            ->assertSessionHasErrors('receptor');

        $this->configure(['enabled' => '0']);

        Http::fake([self::SEND => Http::sequence()
            ->push(self::accepted(31))
            ->push(['return' => ['status' => 501, 'message' => 'x'], 'entries' => null], 501)]);

        $this->loginAs()
            ->post(route('sms-notifications.settings.test'), ['receptor' => '021-12345678'])
            ->assertSessionHasErrors('receptor');
        Http::assertNothingSent();

        // The flash notifier keeps every message of the test process in memory; start each check from an empty list.
        flash()->clear();
        session()->forget('flash_notification');
        $this->loginAs()
            ->post(route('sms-notifications.settings.test'), ['receptor' => '+98 912 123 4567', 'message' => 'سلام'])
            ->assertRedirect(route('sms-notifications.settings.edit'));
        $this->assertFlashLevel('success');

        flash()->clear();
        session()->forget('flash_notification');
        $this->loginAs()
            ->post(route('sms-notifications.settings.test'), ['receptor' => '۰۹۱۲۱۲۳۴۵۶۷'])
            ->assertRedirect(route('sms-notifications.settings.edit'));
        $this->assertFlashLevel('danger');

        $tests = Message::where('event', Message::EVENT_TEST)->orderBy('id')->get();
        $this->assertSame([Message::SENT, Message::REFUSED], $tests->pluck('status')->all());
        $this->assertSame(['09121234567', '09121234567'], $tests->pluck('receptor')->all());
        $this->assertSame(501, $tests[1]->last_code);
    }

    public function testTestMessagesAreLimitedToFivePerMinute(): void
    {
        $this->configure();
        Http::fake([self::SEND => Http::response(self::accepted())]);
        $this->withExceptionHandling();

        for ($i = 1; $i <= 5; $i++) {
            $this->loginAs()
                ->post(route('sms-notifications.settings.test'), ['receptor' => '09121234567'])
                ->assertRedirect(route('sms-notifications.settings.edit'))
                ->assertSessionDoesntHaveErrors();
        }

        $this->loginAs()
            ->post(route('sms-notifications.settings.test'), ['receptor' => '09121234567'])
            ->assertRedirect(route('sms-notifications.settings.edit'))
            ->assertSessionHasErrors(['receptor' => trans('sms-notifications::general.settings.test_too_many')]);

        $this->assertCount(5, $this->sendRequests());
        $this->assertSame(5, Message::where('event', Message::EVENT_TEST)->count());
    }

    // ------------------------------------------------------------------ companies

    public function testAnotherCompanySeesNeitherTheKeyNorTheMessages(): void
    {
        $this->configure();
        Http::fake([self::SEND => Http::response(self::accepted())]);
        $this->invoice($this->customer(), true);
        $message = Message::sole();
        $alpha = company_id();

        $beta = $this->dispatch(new CreateCompany([
            'name' => 'Beta', 'email' => 'beta@example.test', 'currency' => 'IRR', 'locale' => 'fa-IR', 'enabled' => '1',
        ]));
        $this->user->companies()->attach($beta->id);
        $beta->makeCurrent();

        // A new company is sent to the setup wizard until it is completed.
        setting()->set('wizard.completed', 1);
        setting()->save();

        $this->assertNull(Message::find($message->id));
        $this->assertFalse(SmsSettings::current()->hasApiKey());

        $this->loginAs(null, $beta)
            ->get(route('sms-notifications.settings.edit', ['company_id' => $beta->id]))
            ->assertOk()
            ->assertSee(trans('sms-notifications::general.settings.api_key_none'))
            ->assertDontSee('••••••••cdef', false);

        $this->loginAs(null, $beta)
            ->get(route('sms-notifications.messages.index', ['company_id' => $beta->id]))
            ->assertOk()
            ->assertSee(trans('sms-notifications::general.messages.empty'));

        $this->withExceptionHandling();
        $response = $this->loginAs(null, $beta)->patch(route('sms-notifications.messages.refresh', ['company_id' => $beta->id, 'message' => $message->id]));
        $this->assertNotSame(200, $response->getStatusCode());

        Http::assertNotSent(fn (Request $request) => str_contains($request->url(), '/sms/status.json'));

        company($alpha)->makeCurrent();
        $this->assertSame(Message::SENT, Message::find($message->id)->status);
    }
}
