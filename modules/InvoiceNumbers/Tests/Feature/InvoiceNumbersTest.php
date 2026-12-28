<?php

namespace Modules\InvoiceNumbers\Tests\Feature;

use App\Interfaces\Utility\DocumentNumber;
use App\Jobs\Common\CreateCompany;
use App\Jobs\Document\CreateDocument;
use App\Jobs\Document\DeleteDocument;
use App\Jobs\Document\UpdateDocument;
use App\Models\Common\Contact;
use App\Models\Common\Item;
use App\Models\Document\Document;
use Illuminate\Support\Facades\DB;
use Modules\InvoiceNumbers\Contracts\NumberSource;
use Modules\InvoiceNumbers\Exceptions\NumberAlreadyUsed;
use Modules\InvoiceNumbers\Support\InvoiceNumberSettings;
use Modules\InvoiceNumbers\Tests\Support\SequenceNumberSource;
use Tests\Feature\FeatureTestCase;

/**
 * Random, never-repeating invoice numbers.
 */
class InvoiceNumbersTest extends FeatureTestCase
{
    protected function numbers(): DocumentNumber
    {
        return app(DocumentNumber::class);
    }

    protected function useSource(array $values): SequenceNumberSource
    {
        $source = new SequenceNumberSource($values);

        $this->app->instance(NumberSource::class, $source);

        return $source;
    }

    protected function customer(): Contact
    {
        return Contact::where('email', 'customer@company.com')->firstOrFail();
    }

    protected function invoiceData(string $number, array $overrides = []): array
    {
        $contact = $this->customer();
        $item = Item::factory()->enabled()->create();

        return Document::factory()->invoice()->raw(array_merge([
            'document_number' => $number,
            'contact_id' => $contact->id,
            'contact_name' => $contact->name,
            'contact_email' => $contact->email,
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
        ], $overrides));
    }

    protected function createInvoice(string $number): Document
    {
        return $this->dispatch(new CreateDocument($this->invoiceData($number)));
    }

    protected function reserved(string $number, string $type = Document::INVOICE_TYPE, ?int $company_id = null): bool
    {
        return DB::table('invoice_number_reservations')
            ->where('company_id', $company_id ?? company_id())
            ->where('type', $type)
            ->where('number', $number)
            ->exists();
    }

    // ------------------------------------------------------------------ installation and modes

    public function testCompaniesGetTheModuleWithRandomNumbersSwitchedOn(): void
    {
        $this->assertTrue(DB::table('modules')->where('company_id', company_id())->where('alias', 'invoice-numbers')->where('enabled', 1)->exists());
        $this->assertTrue(InvoiceNumberSettings::current()->random());
        $this->assertSame(8, InvoiceNumberSettings::current()->digits());

        $fresh = $this->dispatch(new CreateCompany(['name' => 'Fresh', 'email' => 'fresh@example.test', 'currency' => 'IRR', 'locale' => 'fa-IR', 'enabled' => '1']));

        $this->assertTrue(DB::table('modules')->where('company_id', $fresh->id)->where('alias', 'invoice-numbers')->where('enabled', 1)->exists());
    }

    public function testInvoiceNumbersAreRandomWithThePrefixAndDigits(): void
    {
        $this->useSource([31415926, 27182818]);

        $prefix = setting('invoice.number_prefix');

        $this->assertSame($prefix . '31415926', $this->numbers()->getNextNumber(Document::INVOICE_TYPE, null));
        $this->assertSame($prefix . '27182818', $this->numbers()->getNextNumber(Document::INVOICE_TYPE, null));
    }

    public function testBillsAndRecurringTemplatesKeepTheirSequentialNumbers(): void
    {
        $this->useSource([11111111]);

        $bill = $this->numbers()->getNextNumber(Document::BILL_TYPE, null);
        $recurring = $this->numbers()->getNextNumber(Document::INVOICE_RECURRING_TYPE, null);

        $this->assertSame(setting('bill.number_prefix') . str_pad((string) setting('bill.number_next'), (int) setting('bill.number_digit'), '0', STR_PAD_LEFT), $bill);
        $this->assertStringNotContainsString('11111111', $recurring);
    }

    public function testSequentialNumbersWhenTheSettingIsOffOrTheModuleIsDisabled(): void
    {
        $this->useSource([22222222, 33333333]);

        $sequential = setting('invoice.number_prefix') . str_pad((string) setting('invoice.number_next'), (int) setting('invoice.number_digit'), '0', STR_PAD_LEFT);

        setting()->set(InvoiceNumberSettings::PREFIX . 'random', '0');
        setting()->save();
        $this->assertSame($sequential, $this->numbers()->getNextNumber(Document::INVOICE_TYPE, null));

        setting()->set(InvoiceNumberSettings::PREFIX . 'random', '1');
        setting()->save();
        DB::table('modules')->where('company_id', company_id())->where('alias', 'invoice-numbers')->update(['enabled' => 0]);
        $this->assertSame($sequential, $this->numbers()->getNextNumber(Document::INVOICE_TYPE, null));
    }

    // ------------------------------------------------------------------ never repeating

    public function testSavedNumbersAreReservedAndNeverHandedOutAgain(): void
    {
        $prefix = setting('invoice.number_prefix');

        $invoice = $this->createInvoice($prefix . '12345678');
        $this->assertTrue($this->reserved($prefix . '12345678'));

        // Deleting the invoice does not free its number.
        $this->dispatch(new DeleteDocument($invoice));
        $this->assertTrue($this->reserved($prefix . '12345678'));

        // The generator skips the taken draw.
        $this->useSource([12345678, 87654321]);
        $this->assertSame($prefix . '87654321', $this->numbers()->getNextNumber(Document::INVOICE_TYPE, null));
    }

    public function testTypingTheNumberOfADeletedInvoiceIsAFieldError(): void
    {
        $prefix = setting('invoice.number_prefix');
        $invoice = $this->createInvoice($prefix . '55555555');
        $this->dispatch(new DeleteDocument($invoice));

        $this->withExceptionHandling();

        $this->loginAs()
            ->postJson(route('invoices.store'), $this->invoiceData($prefix . '55555555'))
            ->assertStatus(422)
            ->assertJsonValidationErrors(['document_number' => trans('invoice-numbers::general.errors.used')]);

        $this->assertSame(0, Document::where('document_number', $prefix . '55555555')->count());
    }

    public function testTheDatabaseRefusesADuplicateThatBypassesTheForm(): void
    {
        $prefix = setting('invoice.number_prefix');
        $this->createInvoice($prefix . '66666666');

        try {
            // As an import does: straight to the model, no form request.
            Document::create(array_merge($this->invoiceData($prefix . '66666666'), ['amount' => 0]));
            $this->fail('A duplicate number was saved.');
        } catch (NumberAlreadyUsed $e) {
            $this->assertSame(trans('invoice-numbers::general.errors.used'), $e->getMessage());
        }

        $this->assertSame(1, Document::where('document_number', $prefix . '66666666')->count());
    }

    public function testChangingTheNumberReservesTheNewOneAndKeepsTheOldOneTaken(): void
    {
        $prefix = setting('invoice.number_prefix');
        $invoice = $this->createInvoice($prefix . '10000001');

        $this->dispatch(new UpdateDocument($invoice, $this->invoiceData($prefix . '10000002')));

        $this->assertSame($prefix . '10000002', $invoice->fresh()->document_number);
        $this->assertTrue($this->reserved($prefix . '10000001'));
        $this->assertTrue($this->reserved($prefix . '10000002'));

        $other = $this->createInvoice($prefix . '10000003');
        $this->expectException(NumberAlreadyUsed::class);
        $this->dispatch(new UpdateDocument($other, $this->invoiceData($prefix . '10000001')));
    }

    public function testDuplicatingAnInvoiceGivesItAFreshRandomNumber(): void
    {
        $prefix = setting('invoice.number_prefix');
        $invoice = $this->createInvoice($prefix . '20000001');

        $this->useSource([20000001, 20000002]);

        $copy = $invoice->duplicate();

        $this->assertSame($prefix . '20000002', $copy->document_number);
        $this->assertTrue($this->reserved($prefix . '20000002'));
    }

    public function testEachCompanyHasItsOwnNumberSpace(): void
    {
        $prefix = setting('invoice.number_prefix');
        $alpha = company_id();
        $this->createInvoice($prefix . '30000001');

        $beta = $this->dispatch(new CreateCompany(['name' => 'Beta', 'email' => 'beta@example.test', 'currency' => 'IRR', 'locale' => 'fa-IR', 'enabled' => '1']));
        $beta->makeCurrent();

        $this->assertFalse($this->reserved($prefix . '30000001', Document::INVOICE_TYPE, $beta->id));

        $this->useSource([30000001]);
        $this->assertSame(setting('invoice.number_prefix') . '30000001', $this->numbers()->getNextNumber(Document::INVOICE_TYPE, null));

        company($alpha)->makeCurrent();
        $this->assertTrue($this->reserved($prefix . '30000001', Document::INVOICE_TYPE, $alpha));
    }

    // ------------------------------------------------------------------ settings

    public function testSettingsCanSwitchModeAndDigitsWithinLimits(): void
    {
        $this->withExceptionHandling();

        $this->loginAs()
            ->post(route('invoice-numbers.settings.update'), ['random' => '1', 'digits' => '10'])
            ->assertRedirect(route('settings.invoice.edit'));

        $this->assertSame(10, InvoiceNumberSettings::current()->digits());

        $this->loginAs()
            ->post(route('invoice-numbers.settings.update'), ['random' => '1', 'digits' => '4'])
            ->assertSessionHasErrors('digits');

        $this->loginAs()
            ->post(route('invoice-numbers.settings.update'), ['random' => '0', 'digits' => '8'])
            ->assertRedirect(route('settings.invoice.edit'));

        $this->assertFalse(InvoiceNumberSettings::current()->random());
    }

    public function testNumberSettingsAreEmbeddedInInvoiceSettingsAndLegacyUrlRedirects(): void
    {
        $this->loginAs()
            ->get(route('settings.invoice.edit'))
            ->assertOk()
            ->assertSee('invoice-numbers-settings')
            ->assertSee(trans('invoice-numbers::general.settings.random'));

        $this->get(route('invoice-numbers.settings.edit'))
            ->assertRedirect(route('settings.invoice.edit'));
    }

    public function testOnlyUsersAllowedToChangeSettingsCanSwitchTheMode(): void
    {
        $user = $this->dispatch(new \App\Jobs\Auth\CreateUser(array_merge(user_model_class()::factory()->enabled()->raw(), [
            'roles' => (string) role_model_class()::where('name', 'accountant')->value('id'),
            'companies' => [company_id()],
        ])));
        DB::table('users')->where('id', $user->id)->update(['enabled' => 1]);

        $this->withExceptionHandling();

        $this->loginAs($user->fresh())
            ->post(route('invoice-numbers.settings.update'), ['random' => '0', 'digits' => '8'])
            ->assertForbidden();

        $this->assertTrue(InvoiceNumberSettings::current()->random());
    }
}
