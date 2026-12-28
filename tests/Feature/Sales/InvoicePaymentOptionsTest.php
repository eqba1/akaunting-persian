<?php

namespace Tests\Feature\Sales;

use App\Events\Document\DocumentMarkedSent;
use App\Jobs\Document\CreateDocument;
use App\Models\Common\Contact;
use App\Models\Common\Item;
use App\Models\Document\Document;
use App\Models\Document\PaymentRequest;
use App\Utilities\Date;
use App\Utilities\InvoicePaymentOptions;
use App\Utilities\Modules;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Tests\Feature\FeatureTestCase;

class InvoicePaymentOptionsTest extends FeatureTestCase
{
    protected function draft(float $price = 150): Document
    {
        $contact = Contact::customer()->first();
        $item = Item::factory()->enabled()->create();

        return $this->dispatch(new CreateDocument(Document::factory()->invoice()->raw([
            'contact_id' => $contact->id, 'contact_name' => $contact->name, 'contact_email' => $contact->email,
            'status' => 'draft', 'currency_code' => 'USD', 'currency_rate' => 1,
            'issued_at' => Date::now()->subDays(3)->toDateTimeString(), 'due_at' => Date::now()->addDays(10)->toDateTimeString(),
            'items' => [['type' => 'invoice', 'item_id' => $item->id, 'name' => 'Consulting line', 'quantity' => '1', 'price' => $price, 'currency' => 'USD', 'tax_ids' => []]],
        ])))->fresh();
    }

    /** Cash, bank transfer and cheque as offline methods, as the Persian installation has them. */
    protected function offlineMethods(): void
    {
        setting()->set('offline-payments.methods', json_encode([
            ['code' => 'offline-payments.cash.1', 'name' => 'Cash', 'customer' => '0', 'order' => '1', 'description' => null],
            ['code' => 'offline-payments.bank_transfer.2', 'name' => 'Bank Transfer', 'customer' => '0', 'order' => '2', 'description' => null],
            ['code' => 'offline-payments.cheque.9', 'name' => 'Cheque', 'customer' => '0', 'order' => '9', 'description' => null],
        ]));
        setting()->save();
        Modules::clearPaymentMethodsCache();
    }

    protected function choose(Document $invoice, array $options)
    {
        return $this->loginAs()->patch(route('invoices.payment-options.update', $invoice->id), ['payment_options' => $options]);
    }

    protected function sent(Document $invoice, array $options): Document
    {
        $this->choose($invoice, $options)->assertRedirect(route('invoices.show', $invoice->id));
        event(new DocumentMarkedSent($invoice->fresh()));

        return $invoice->fresh();
    }

    protected function signedUrl(Document $invoice, string $route = 'signed.invoices.show'): string
    {
        app('url')->defaults(['company_id' => $invoice->company_id]);

        return URL::signedRoute($route, [$invoice->id]);
    }

    public function testDraftCannotBeSentUntilPaymentOptionsAreDecided(): void
    {
        $invoice = $this->draft();

        $this->assertTrue(InvoicePaymentOptions::sendBlocked($invoice));

        $show = $this->loginAs()->get(route('invoices.show', $invoice->id))->assertOk()->getContent();
        $this->assertStringContainsString('data-testid="invoice-payment-options-undecided"', $show);
        $this->assertStringContainsString('data-testid="send-blocked"', $show);
        $this->assertStringNotContainsString('id="show-slider-actions-mark-sent-invoice"', $show);

        $this->loginAs()->get(route('invoices.sent', $invoice->id))->assertRedirect();
        $this->assertSame('draft', $invoice->fresh()->status);

        $this->loginAs()->get(route('modals.invoices.share.create', $invoice->id))->assertJson(['success' => false]);
        $this->loginAs()->get(route('modals.invoices.emails.create', $invoice->id))->assertJson(['success' => false]);

        // Leaving every option unticked is a decision too.
        $this->choose($invoice, [])->assertRedirect(route('invoices.show', $invoice->id));
        $this->assertSame([], $invoice->fresh()->payment_options);
        $this->assertFalse(InvoicePaymentOptions::sendBlocked($invoice->fresh()));

        $this->loginAs()->get(route('invoices.sent', $invoice->id))->assertRedirect();
        $this->assertSame('sent', $invoice->fresh()->status);
    }

    public function testCustomerPageOffersOnlyTheChosenOptionsAsAList(): void
    {
        $this->offlineMethods();
        $invoice = $this->sent($this->draft(), ['cheque']);

        $html = $this->get($this->signedUrl($invoice))->assertOk()->getContent();

        $this->assertStringContainsString('data-option="cheque"', $html);
        $this->assertStringNotContainsString('data-option="bank_transfer"', $html);
        $this->assertStringNotContainsString('data-option="online"', $html);
        // Cash is never offered to customers.
        $this->assertStringNotContainsString('data-option="cash"', $html);
        $this->assertStringContainsString('id="tabs-payment-method-offline-payments.cheque.9-tab"', $html);
        // Manual options load the review form, never the offline module's confirm.
        $this->assertStringContainsString('signed\/invoices\/' . $invoice->id . '\/payment-requests', $html);
        $this->assertStringNotContainsString('class="si-discount__row"', $html);
        $this->assertStringContainsString('data-testid="ci-item-quantity"', $html);

        $card = $this->getJson($this->signedUrl($invoice, 'signed.invoices.payment-requests.show') . '&payment_method=offline-payments.cheque.9')
            ->assertOk()->json('html');
        $this->assertStringContainsString('data-testid="payment-request-form"', $card);
        $this->assertStringContainsString('name="sayad_id"', $card);

        $refused = $this->getJson($this->signedUrl($invoice, 'signed.invoices.payment-requests.show') . '&payment_method=offline-payments.bank_transfer.2')
            ->assertOk()->json('html');
        $this->assertStringNotContainsString('payment-request-form', $refused);
    }

    public function testChequeAndTransferCardsShowTheSellerAccountsMarkedForInvoices(): void
    {
        $this->offlineMethods();

        $shown = $this->dispatch(new \App\Jobs\Banking\CreateAccount([
            'company_id' => company_id(), 'type' => 'bank', 'name' => 'Melli main', 'number' => '0101234567',
            'currency_code' => 'USD', 'opening_balance' => 0, 'bank_name' => 'Bank Melli', 'enabled' => 1, 'default_account' => 0,
        ]));
        $hidden = $this->dispatch(new \App\Jobs\Banking\CreateAccount([
            'company_id' => company_id(), 'type' => 'bank', 'name' => 'Private', 'number' => '0909090909',
            'currency_code' => 'USD', 'opening_balance' => 0, 'bank_name' => 'Hidden Bank', 'enabled' => 1, 'default_account' => 0,
        ]));

        $this->loginAs()->patch(route('cheques.bank-details.update', $shown->id), [
            'kind' => 'bank', 'iban' => 'IR820540102680020817909002', 'holder_name' => 'Ali Rezaei',
            'holder_national_id' => '0012345679', 'show_on_invoice' => '1',
        ])->assertRedirect();
        $this->loginAs()->patch(route('cheques.bank-details.update', $hidden->id), [
            'kind' => 'bank', 'holder_name' => 'Somebody Else', 'show_on_invoice' => '0',
        ])->assertRedirect();

        $invoice = $this->sent($this->draft(), ['cheque', 'bank_transfer']);
        auth()->logout();

        $cheque = $this->getJson($this->signedUrl($invoice, 'signed.invoices.payment-requests.show') . '&payment_method=offline-payments.cheque.9')->json('html');
        $this->assertStringContainsString('data-testid="payment-request-payee"', $cheque);
        $this->assertStringContainsString('Ali Rezaei', $cheque);
        $this->assertStringContainsString('0012345679', $cheque);
        $this->assertStringNotContainsString('Somebody Else', $cheque);

        $transfer = $this->getJson($this->signedUrl($invoice, 'signed.invoices.payment-requests.show') . '&payment_method=offline-payments.bank_transfer.2')->json('html');
        $this->assertStringContainsString('data-testid="payment-request-account"', $transfer);
        $this->assertStringContainsString('0101234567', $transfer);
        $this->assertStringContainsString('IR820540102680020817909002', $transfer);
        $this->assertStringContainsString('Bank Melli', $transfer);
        $this->assertStringContainsString('Ali Rezaei', $transfer);
        $this->assertStringNotContainsString('0909090909', $transfer);
        // A single account is shown directly, without bank buttons.
        $this->assertStringNotContainsString('data-testid="payment-request-bank"', $transfer);

        // With several accounts the customer picks a bank first; details stay hidden until then.
        $this->loginAs()->patch(route('cheques.bank-details.update', $hidden->id), [
            'kind' => 'bank', 'holder_name' => 'Ali Rezaei', 'show_on_invoice' => '1',
        ])->assertRedirect();
        auth()->logout();

        $transfer = $this->getJson($this->signedUrl($invoice, 'signed.invoices.payment-requests.show') . '&payment_method=offline-payments.bank_transfer.2')->json('html');
        $this->assertSame(2, substr_count($transfer, 'data-testid="payment-request-bank"'));
        $this->assertMatchesRegularExpression('/data-testid="payment-request-bank"(?:(?!<\/button>).)*<span>Bank Melli<\/span>/s', $transfer);
        $this->assertMatchesRegularExpression('/data-testid="payment-request-bank"(?:(?!<\/button>).)*<span>Hidden Bank<\/span>/s', $transfer);
        // The first account is picked by default: its details show and it is the destination.
        $this->assertSame(1, preg_match_all('/data-account-panel="\d" role="tabpanel"\s+hidden/', $transfer));
        $this->assertSame(1, preg_match_all('/class="[^"]*si-request__bank--active/', $transfer));
        $this->assertMatchesRegularExpression('/name="destination_account_id" value="\d+"/', $transfer);
    }

    public function testBankAccountsPageCreatesAnAccountWithItsInvoiceDetails(): void
    {
        $this->loginAs()->get(route('cheques.bank-details.index'))->assertOk()->assertSee('data-testid="bank-details-new"', false);
        $this->loginAs()->get(route('cheques.bank-details.create'))->assertOk()->assertSee('name="currency_code"', false);

        $this->loginAs()->post(route('cheques.bank-details.store'), [
            'name' => 'Mellat business', 'number' => '5566778899', 'bank_name' => 'Bank Mellat', 'currency_code' => 'USD',
            'opening_balance' => '0', 'kind' => 'bank', 'iban' => '820540102680020817909002', 'holder_name' => 'Sara Ahmadi',
            'holder_national_id' => '0098765434', 'show_on_invoice' => '1',
        ])->assertRedirect(route('cheques.bank-details.index'));

        $account = \App\Models\Banking\Account::where('number', '5566778899')->firstOrFail();
        $this->assertSame('Bank Mellat', $account->bank_name);

        $detail = \Modules\Cheques\Models\BankDetail::where('account_id', $account->id)->firstOrFail();
        $this->assertTrue($detail->show_on_invoice);
        $this->assertSame('0098765434', $detail->holder_national_id);
        $this->assertSame('IR820540102680020817909002', $detail->iban);

        $this->assertSame('Sara Ahmadi', \App\Utilities\SellerAccounts::chequePayees('USD')[0]['holder_name']);
    }

    public function testBankDetailsAcceptPersianDigitsAndExplainMistakesInPersian(): void
    {
        app()->setLocale('fa-IR');

        $account = $this->dispatch(new \App\Jobs\Banking\CreateAccount([
            'company_id' => company_id(), 'type' => 'bank', 'name' => 'Saman', 'number' => '1234',
            'currency_code' => 'USD', 'opening_balance' => 0, 'bank_name' => 'Saman', 'enabled' => 1, 'default_account' => 0,
        ]));

        // Persian digits and a Sheba without "IR" are normalised, then check-digit validated.
        $this->loginAs()->patch(route('cheques.bank-details.update', $account->id), [
            'kind' => 'bank', 'holder_name' => 'سارا احمدی', 'holder_national_id' => '۰۰۱۲۳۴۵۶۷۹',
            'iban' => '۸۲۰۵۴۰۱۰۲۶۸۰۰۲۰۸۱۷۹۰۹۰۰۲', 'show_on_invoice' => '1',
        ])->assertRedirect(route('cheques.bank-details.index'));

        $detail = \Modules\Cheques\Models\BankDetail::where('account_id', $account->id)->firstOrFail();
        $this->assertSame('0012345679', $detail->holder_national_id);
        $this->assertSame('IR820540102680020817909002', $detail->iban);

        $errors = [];

        try {
            $this->loginAs()->patch(route('cheques.bank-details.update', $account->id), [
                'kind' => 'bank', 'holder_national_id' => '0012345678', 'iban' => 'IR123123123123123123123123',
                'card_number' => '1231231231231231', 'show_on_invoice' => '1',
            ]);
        } catch (ValidationException $e) {
            $errors = $e->errors();
        }

        $this->assertSame([trans('cheques::general.validation.national_id_checksum')], $errors['holder_national_id'] ?? null);
        $this->assertSame([trans('cheques::general.validation.sheba_checksum')], $errors['iban'] ?? null);
        $this->assertSame([trans('cheques::general.validation.card_checksum')], $errors['card_number'] ?? null);
        $this->assertSame([trans('cheques::general.validation.holder_required')], $errors['holder_name'] ?? null);
        $this->assertStringContainsString('کد ملی', trans('cheques::general.validation.national_id_checksum', [], 'fa-IR'));

        $page = $this->loginAs()->get(route('cheques.bank-details.edit', $account->id))->assertOk()->getContent();
        $this->assertStringContainsString('data-rule="national_id"', $page);
        $this->assertStringContainsString('data-error-for="holder_national_id"', $page);
        $this->assertStringContainsString(trans('cheques::general.hints.holder_national_id'), $page);
    }

    public function testNoOptionsMeansNoPaymentOnTheCustomerPage(): void
    {
        $this->offlineMethods();
        $invoice = $this->sent($this->draft(), []);

        $html = $this->get($this->signedUrl($invoice))->assertOk()->getContent();

        $this->assertStringContainsString('data-payable="0"', $html);
        $this->assertStringNotContainsString('data-testid="ci-payment"', $html);
    }

    public function testAdminRecordsCashAndConfirmsItWhenTheMoneyArrives(): void
    {
        $this->offlineMethods();
        $invoice = $this->sent($this->draft(150), []);

        $show = $this->loginAs()->get(route('invoices.show', $invoice->id))->assertOk()->getContent();
        $this->assertStringContainsString('data-testid="invoice-cash-payment-form"', $show);

        $this->loginAs()->post(route('invoices.cash-payment.store', $invoice->id), [
            'amount' => '150',
            'paid_at' => now()->toDateString(),
            'note' => '{{ 7*7 }} at the office',
        ])->assertRedirect(route('invoices.show', $invoice->id));

        $request = PaymentRequest::where('document_id', $invoice->id)->firstOrFail();
        $this->assertSame(PaymentRequest::PENDING, $request->status);
        $this->assertSame('cash', $request->option);
        $this->assertSame('admin', $request->origin);
        $this->assertSame('offline-payments.cash.1', $request->payment_method);
        $this->assertCount(0, $invoice->fresh()->transactions);

        $list = $this->loginAs()->get(route('invoices.index'))->assertOk()->getContent();
        $this->assertStringContainsString(trans('invoice_payments.badges.cash'), $list);

        $show = $this->loginAs()->get(route('invoices.show', $invoice->id))->assertOk()->getContent();
        $this->assertStringContainsString('data-testid="invoice-payment-request-pending"', $show);
        $this->assertStringNotContainsString('data-testid="invoice-cash-payment-form"', $show);
        $this->assertMatchesRegularExpression('/v-pre[^>]*>(?:(?!<\/dl>).)*\{\{ 7\*7 \}\}/s', $show);

        // The customer sees that a payment awaits the seller, and cannot submit anything meanwhile.
        auth()->logout();
        $page = $this->get($this->signedUrl($invoice))->assertOk()->getContent();
        $this->assertStringContainsString('data-testid="ci-pending-request"', $page);

        // A customer cannot declare cash.
        $this->post($this->signedUrl($invoice, 'signed.invoices.payment-requests.submit'), [
            'payment_method' => 'offline-payments.cash.1', 'amount' => '10', 'paid_at' => now()->toDateString(),
        ]);
        $this->assertSame(1, PaymentRequest::where('document_id', $invoice->id)->count());

        $this->loginAs()->post(route('invoices.payment-requests.approve', [$invoice->id, $request->id]), [
            'account_id' => setting('default.account'),
        ])->assertRedirect(route('invoices.show', $invoice->id));

        $this->assertSame(PaymentRequest::APPROVED, $request->fresh()->status);
        $this->assertSame('paid', $invoice->fresh()->status);
        $transaction = $invoice->fresh()->transactions->first();
        $this->assertSame('offline-payments.cash.1', $transaction->payment_method);
        $this->assertEquals(150, $transaction->amount);

        // Approving twice never records twice.
        $this->loginAs()->post(route('invoices.payment-requests.approve', [$invoice->id, $request->id]), [
            'account_id' => setting('default.account'),
        ]);
        $this->assertCount(1, $invoice->fresh()->transactions);
    }

    public function testRejectedRequestNeedsANoteAndRecordsNothing(): void
    {
        $this->offlineMethods();
        $invoice = $this->sent($this->draft(150), ['bank_transfer']);
        auth()->logout();

        // A transfer is declared by the text of its receipt alone; the amount defaults to the balance.
        $this->post($this->signedUrl($invoice, 'signed.invoices.payment-requests.submit'), [
            'payment_method' => 'offline-payments.bank_transfer.2',
            'receipt_text' => "حواله پایا\nمبلغ ۱۵۰\nپیگیری TR123456",
        ])->assertRedirect();

        $request = PaymentRequest::where('document_id', $invoice->id)->firstOrFail();
        $this->assertStringContainsString('TR123456', $request->details['receipt_text']);
        $this->assertEquals(150, $request->amount);

        try {
            $this->loginAs()->post(route('invoices.payment-requests.reject', [$invoice->id, $request->id]), []);
            $this->fail('A rejection without a note must fail validation.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('review_note', $e->errors());
        }

        $this->loginAs()->post(route('invoices.payment-requests.reject', [$invoice->id, $request->id]), ['review_note' => 'Not received'])
            ->assertRedirect(route('invoices.show', $invoice->id));

        $this->assertSame(PaymentRequest::REJECTED, $request->fresh()->status);
        $this->assertCount(0, $invoice->fresh()->transactions);
    }

    public function testRequestForAMethodTheAdminDidNotAllowIsRefused(): void
    {
        $this->offlineMethods();
        $invoice = $this->sent($this->draft(150), ['cash']);
        auth()->logout();

        $this->post($this->signedUrl($invoice, 'signed.invoices.payment-requests.submit'), [
            'payment_method' => 'offline-payments.cheque.9',
            'amount' => '150',
            'cheque_number' => '123456',
            'sayad_id' => '1234567890123456',
            'bank_name' => 'Melli',
            'due_at' => now()->addMonth()->toDateString(),
        ])->assertRedirect();

        $this->assertSame(0, PaymentRequest::where('document_id', $invoice->id)->count());
    }

    public function testChequeRequestIsStoredWithItsDetails(): void
    {
        $this->offlineMethods();
        $invoice = $this->sent($this->draft(150), ['cheque']);
        auth()->logout();

        $this->post($this->signedUrl($invoice, 'signed.invoices.payment-requests.submit'), [
            'payment_method' => 'offline-payments.cheque.9',
            'amount' => '150',
            'cheque_number' => '۱۲۳۴۵۶',
            'sayad_id' => '1234567890123456',
            'bank_name' => 'Melli',
            'due_at' => now()->addMonth()->toDateString(),
        ])->assertRedirect();

        $request = PaymentRequest::where('document_id', $invoice->id)->firstOrFail();
        $this->assertSame('cheque', $request->option);
        $this->assertSame('123456', $request->details['cheque_number']);
        $this->assertSame(now()->addMonth()->toDateString(), $request->details['due_at']);
    }

    /** A seller account shown on invoices (Receipts & Payments > Bank accounts). */
    protected function sellerAccount(string $bank, string $number, string $currency = 'USD'): \App\Models\Banking\Account
    {
        $account = $this->dispatch(new \App\Jobs\Banking\CreateAccount([
            'company_id' => company_id(), 'type' => 'bank', 'name' => $bank, 'number' => $number,
            'currency_code' => $currency, 'opening_balance' => 0, 'bank_name' => $bank, 'enabled' => 1, 'default_account' => 0,
        ]));

        \Modules\Cheques\Models\BankDetail::create([
            'company_id' => company_id(), 'account_id' => $account->id, 'kind' => 'bank',
            'holder_name' => 'Ali Rezaei', 'holder_national_id' => '0012345679', 'show_on_invoice' => true,
        ]);

        return $account;
    }

    public function testTransferIsBookedIntoTheAccountTheCustomerPaidTo(): void
    {
        $this->offlineMethods();
        $this->sellerAccount('Melli', '1111111111');
        $mellat = $this->sellerAccount('Mellat', '2222222222');
        $invoice = $this->sent($this->draft(150), ['bank_transfer']);
        auth()->logout();

        $fields = [
            'payment_method' => 'offline-payments.bank_transfer.2',
            'receipt_text' => 'پیگیری TR998877 مبلغ ۱۵۰',
        ];

        // With several accounts the customer must say which one; an account not shown on invoices is refused.
        try {
            $this->post($this->signedUrl($invoice, 'signed.invoices.payment-requests.submit'), $fields);
            $this->fail('The destination account is required.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('destination_account_id', $e->errors());
        }

        $this->post($this->signedUrl($invoice, 'signed.invoices.payment-requests.submit'), $fields + ['destination_account_id' => setting('default.account')]);
        $this->assertSame(0, PaymentRequest::where('document_id', $invoice->id)->count());

        $this->post($this->signedUrl($invoice, 'signed.invoices.payment-requests.submit'), $fields + ['destination_account_id' => $mellat->id])->assertRedirect();

        $request = PaymentRequest::where('document_id', $invoice->id)->firstOrFail();
        $this->assertSame($mellat->id, $request->details['account_id']);
        $this->assertStringContainsString('Mellat', $request->details['account']);

        // The review pre-selects that account; approving books the money into it.
        $show = $this->loginAs()->get(route('invoices.show', $invoice->id))->getContent();
        $this->assertMatchesRegularExpression('/<option value="' . $mellat->id . '"\s+selected/', $show);

        $this->loginAs()->post(route('invoices.payment-requests.approve', [$invoice->id, $request->id]), ['account_id' => $mellat->id])
            ->assertRedirect(route('invoices.show', $invoice->id));

        $transaction = $invoice->fresh()->transactions->first();
        $this->assertSame($mellat->id, $transaction->account_id);
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function testApprovedChequeIsRegisteredInTheChequesModule(): void
    {
        $this->offlineMethods();
        $invoice = $this->sent($this->draft(150), ['cheque']);
        auth()->logout();

        $due = now()->addMonth()->toDateString();

        $this->post($this->signedUrl($invoice, 'signed.invoices.payment-requests.submit'), [
            'payment_method' => 'offline-payments.cheque.9', 'amount' => '150', 'cheque_number' => '778899',
            'sayad_id' => '1234567890123456', 'bank_name' => 'Melli', 'due_at' => $due, 'owner_name' => 'Customer',
        ])->assertRedirect();

        $request = PaymentRequest::where('document_id', $invoice->id)->firstOrFail();

        // Declaring a cheque registers nothing yet: it may never arrive.
        $this->assertSame(0, \Modules\Cheques\Models\Cheque::where('number', '778899')->count());

        $this->loginAs()->post(route('invoices.payment-requests.approve', [$invoice->id, $request->id]), ['account_id' => setting('default.account')])
            ->assertRedirect(route('invoices.show', $invoice->id));

        $request->refresh();
        $this->assertSame(PaymentRequest::APPROVED, $request->status, (string) session('flash_notification')?->last()['message']);
        $this->assertNotNull($request->voucher_id);

        $cheque = \Modules\Cheques\Models\Cheque::where('number', '778899')->firstOrFail();
        $this->assertSame(\Modules\Cheques\Models\Cheque::RECEIVED, $cheque->direction);
        $this->assertSame(\Modules\Cheques\Models\Cheque::IN_HAND, $cheque->status);
        $this->assertSame('1234567890123456', $cheque->sayad_id);
        $this->assertSame($due, $cheque->due_at->toDateString());
        $this->assertEquals(150, $cheque->amount);
        $this->assertSame($request->voucher_id, $cheque->voucher_id);
        $this->assertSame('paid', $invoice->fresh()->status);
    }

    public function testDuplicateMustDecideAgain(): void
    {
        $invoice = $this->sent($this->draft(), ['cash']);

        $copy = $invoice->duplicate();

        $this->assertNull($copy->payment_options);
        $this->assertTrue(InvoicePaymentOptions::sendBlocked($copy));
    }

    public function testAdminPageShowsTheInvoiceAsAnA4Sheet(): void
    {
        $invoice = $this->draft();

        $html = $this->loginAs()->get(route('invoices.show', $invoice->id))->assertOk()->getContent();

        $this->assertStringContainsString('data-document-preview-page', $html);
        $this->assertStringContainsString('public/css/document-preview.css', $html);
    }
}
