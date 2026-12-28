<?php

namespace Tests\Feature\Portal;

use App\Events\Document\DocumentMarkedSent;
use App\Jobs\Banking\CreateBankingDocumentTransaction;
use App\Jobs\Document\CancelDocument;
use App\Jobs\Document\CreateDocument;
use App\Models\Common\Contact;
use App\Models\Common\Item;
use App\Models\Document\Document;
use App\Utilities\Date;
use App\Utilities\Modules;
use Illuminate\Support\Facades\URL;
use Tests\Feature\FeatureTestCase;

class CustomerInvoicePageTest extends FeatureTestCase
{
    protected function invoice(float $price = 150, array $overrides = []): Document
    {
        $contact = Contact::customer()->first();
        $item = Item::factory()->enabled()->create();

        $invoice = $this->dispatch(new CreateDocument(Document::factory()->invoice()->raw(array_merge([
            'contact_id' => $contact->id, 'contact_name' => $contact->name, 'contact_email' => $contact->email,
            'status' => 'draft', 'currency_code' => 'USD', 'currency_rate' => 1,
            'issued_at' => Date::now()->subDays(3)->toDateTimeString(), 'due_at' => Date::now()->addDays(10)->toDateTimeString(),
            'items' => [['type' => 'invoice', 'item_id' => $item->id, 'name' => 'Consulting line', 'quantity' => '1', 'price' => $price, 'currency' => 'USD', 'tax_ids' => []]],
        ], $overrides))));

        event(new DocumentMarkedSent($invoice));

        return $invoice->fresh();
    }

    /** Offers one customer payment method (bank transfer; cash is never offered to customers). */
    protected function offerPaymentMethod(): void
    {
        setting()->set('offline-payments.methods', json_encode([
            ['code' => 'offline-payments.cash.1', 'name' => 'Cash', 'customer' => '1', 'order' => '1', 'description' => null],
            ['code' => 'offline-payments.bank_transfer.2', 'name' => 'Bank Transfer', 'customer' => '1', 'order' => '2', 'description' => null],
        ]));
        setting()->save();
        Modules::clearPaymentMethodsCache();
    }

    protected function signed(Document $invoice, string $route = 'signed.invoices.show')
    {
        app('url')->defaults(['company_id' => $invoice->company_id]);

        return $this->get(URL::signedRoute($route, [$invoice->id]));
    }

    protected function pay(Document $invoice, float $amount): void
    {
        $this->dispatch(new CreateBankingDocumentTransaction($invoice->fresh(), [
            'type' => 'income', 'number' => 'T-' . uniqid(), 'amount' => $amount, 'currency_code' => 'USD', 'currency_rate' => 1,
            'account_id' => setting('default.account'), 'payment_method' => 'offline-payments.cash.1',
        ]));
    }

    public function testPayableInvoiceShowsTheEssentialsAndOnePayAction(): void
    {
        $this->offerPaymentMethod();
        $invoice = $this->invoice(150);
        $this->pay($invoice, 40);

        $html = $this->signed($invoice)->assertOk()->getContent();

        $this->assertStringContainsString('data-testid="customer-invoice" data-status="partial" data-payable="1"', $html);
        $this->assertStringContainsString($invoice->document_number, $html);
        $this->assertStringContainsString(trans('customer_invoice.statuses.partial'), $html);
        // The card shows the invoice total, and what is left once something is paid.
        $this->assertMatchesRegularExpression('/data-testid="ci-total">.*?150/s', $html);
        $this->assertMatchesRegularExpression('/data-testid="ci-amount-due">.*?110/s', $html);
        $this->assertSame(1, substr_count($html, 'data-testid="ci-payment"'));
        $this->assertSame(1, substr_count($html, 'id="tabs-payment-method-offline-payments.bank_transfer.2-tab"'));
        $this->assertSame(1, substr_count($html, 'v-bind:is="method_show_html"'));
        $this->assertStringContainsString('Consulting line', $html);
        $this->assertStringContainsString('public/css/signed-invoice.css', $html);
        $this->assertStringContainsString('class="si-body"', $html);
        $this->assertStringContainsString('onChangePaymentMethodSigned(', $html);
    }

    public function testCryptoAndDiscountBoxesAreHiddenUntilTheyAreReady(): void
    {
        $this->offerPaymentMethod();
        $invoice = $this->invoice(150);

        $html = $this->signed($invoice)->assertOk()->getContent();

        // Kept in the component behind $showUpcomingFeatures, not rendered for now.
        $this->assertStringNotContainsString('data-testid="si-crypto"', $html);
        $this->assertStringNotContainsString('data-testid="si-discount"', $html);
    }

    public function testCustomerCancelsAnUnpaidInvoiceAfterConfirming(): void
    {
        $invoice = $this->invoice(150);

        $html = $this->signed($invoice)->assertOk()->getContent();

        // The first button only asks; the form with the real submit is hidden until confirmed.
        $this->assertStringContainsString('data-testid="si-cancel-start"', $html);
        $this->assertMatchesRegularExpression('/data-testid="si-cancel-modal"[^>]*x-show="confirming"[^>]*style="display: none"/', $html);
        $this->assertMatchesRegularExpression('/data-testid="si-cancel-modal"(?:(?!<\/section>).)*data-testid="si-cancel-form"/s', $html);
        $this->assertStringContainsString(trans('customer_invoice.signed.cancel_confirm', ['number' => $invoice->document_number]), $html);

        app('url')->defaults(['company_id' => $invoice->company_id]);
        $this->post(URL::signedRoute('signed.invoices.cancel', [$invoice->id]))->assertRedirect();

        $invoice->refresh();
        $this->assertSame('cancelled', $invoice->status);
        $this->assertTrue($invoice->histories()->where('description', 'like', '%' . $invoice->contact_name . '%')->exists());

        $html = $this->signed($invoice)->assertOk()->getContent();
        $this->assertStringNotContainsString('data-testid="si-cancel"', $html);
    }

    public function testCustomerCannotCancelAnInvoiceWithAPaymentOrWithoutTheSignature(): void
    {
        $invoice = $this->invoice(150);
        $this->pay($invoice, 40);

        $html = $this->signed($invoice->fresh())->assertOk()->getContent();
        $this->assertStringNotContainsString('data-testid="si-cancel"', $html);

        app('url')->defaults(['company_id' => $invoice->company_id]);
        $this->post(URL::signedRoute('signed.invoices.cancel', [$invoice->id]))->assertRedirect();
        $this->assertSame('partial', $invoice->fresh()->status);

        $other = $this->invoice(150);

        $this->expectException(\Illuminate\Routing\Exceptions\InvalidSignatureException::class);
        $this->post(route('signed.invoices.cancel', [$other->id]));
    }

    public function testSignedFinishPageStaysOnSignedUrls(): void
    {
        $invoice = $this->invoice(150);
        $this->pay($invoice, 150);

        $html = $this->signed($invoice->fresh(), 'signed.invoices.finish')->assertOk()->getContent();

        $this->assertStringContainsString('data-testid="signed-finish"', $html);
        $this->assertStringContainsString(trans('portal.payment_received'), $html);
        $this->assertStringNotContainsString('/portal/invoices/', $html);
    }

    /**
     * @dataProvider notPayable
     */
    public function testNoPayActionWhenPaymentIsNotValid(string $state): void
    {
        $this->offerPaymentMethod();
        $invoice = $this->invoice(150);

        match ($state) {
            'paid' => $this->pay($invoice, 150),
            'cancelled' => $this->dispatch(new CancelDocument($invoice)),
        };

        $html = $this->signed($invoice->fresh())->assertOk()->getContent();

        $this->assertStringContainsString('data-status="' . $state . '" data-payable="0"', $html);
        // A settled or void invoice keeps showing its amount; only the status changes.
        $this->assertMatchesRegularExpression('/data-testid="ci-total">.*?150/s', $html);
        $this->assertStringNotContainsString('data-testid="ci-amount-due"', $html);
        $this->assertStringNotContainsString('data-testid="ci-payment"', $html);
        $this->assertStringNotContainsString('data-testid="si-cancel"', $html);
        $this->assertStringNotContainsString('tabs-payment-method-', $html);
        $this->assertStringContainsString(trans('customer_invoice.notes.' . $state), $html);
    }

    public static function notPayable(): array
    {
        return ['paid' => ['paid'], 'cancelled' => ['cancelled']];
    }

    public function testOverdueInvoiceIsMarked(): void
    {
        $invoice = $this->invoice(150, [
            'issued_at' => Date::now()->subDays(40)->toDateTimeString(),
            'due_at' => Date::now()->subDays(5)->toDateTimeString(),
        ]);

        $html = $this->signed($invoice)->assertOk()->getContent();

        $this->assertStringContainsString('ci-status--overdue', $html);
        $this->assertStringContainsString(trans('customer_invoice.statuses.overdue'), $html);
    }

    public function testPortalUsesTheSameComponentWithPortalHandlers(): void
    {
        $this->offerPaymentMethod();
        $invoice = $this->invoice(150);
        $customer = Contact::customer()->first()->user;

        $html = $this->loginAs($customer)->get(route('portal.invoices.show', $invoice->id))->assertOk()->getContent();

        $this->assertStringContainsString('data-testid="customer-invoice"', $html);
        $this->assertStringNotContainsString('onChangePaymentMethodSigned(', $html);
        // Cash, cheque and bank transfer are declared for review on the invoice link, never confirmed
        // through the offline module in the portal.
        $this->assertStringNotContainsString('tabs-payment-method-offline-payments', $html);
    }

    public function testAdminPreviewShowsTheSignedLinkDesignUnderAPreviewBar(): void
    {
        $this->offerPaymentMethod();
        $invoice = $this->invoice(150);

        $html = $this->loginAs()->get(route('preview.invoices.show', $invoice->id))->assertOk()->getContent();

        $this->assertStringContainsString('class="si-body"', $html);
        $this->assertStringContainsString('data-testid="preview-bar"', $html);
        $this->assertStringContainsString(route('invoices.show', $invoice->id), $html);
        $this->assertStringContainsString('data-testid="ci-payment"', $html);
        $this->assertStringContainsString(route('preview.invoices.pdf', $invoice->id), $html);
        $this->assertStringContainsString('onChangePaymentMethodSigned(', $html);
        $this->assertStringNotContainsString('class="ci-page"', $html);
    }

    public function testPrintAndPdfOutputsStayFreeOfInteractiveControls(): void
    {
        $this->offerPaymentMethod();
        $invoice = $this->invoice(150);

        $print = $this->signed($invoice, 'signed.invoices.print')->assertOk()->getContent();
        $this->assertStringContainsString($invoice->document_number, $print);
        $this->assertStringNotContainsString('tabs-payment-method-', $print);
        $this->assertStringNotContainsString('ci-pay-cta', $print);

        $pdf = $this->signed($invoice, 'signed.invoices.pdf')->assertOk();
        $this->assertStringStartsWith('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF-', $pdf->getContent());
        $this->assertGreaterThan(2000, strlen($pdf->getContent()));
    }
}
