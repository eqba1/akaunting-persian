<?php

namespace Modules\BankTransfer\Tests\Feature;

use App\Events\Document\DocumentMarkedSent;
use App\Jobs\Banking\CreateAccount;
use App\Jobs\Banking\CreateBankingDocumentTransaction;
use App\Jobs\Common\CreateContact;
use App\Jobs\Document\CreateDocument;
use App\Jobs\Setting\CreateCurrency;
use App\Models\Banking\Account;
use App\Models\Banking\Transaction;
use App\Models\Common\Contact;
use App\Models\Common\Item;
use App\Models\Document\Document;
use App\Utilities\Jalali;
use App\Utilities\Modules;
use App\Utilities\SellerAccounts;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Modules\BankTransfer\Models\Submission;
use Modules\Cheques\Models\BankDetail;
use Modules\BankTransfer\Tests\Unit\IranianBankingTest;
use Tests\Feature\FeatureTestCase;

class BankTransferTest extends FeatureTestCase
{
    protected const CARD = '6037991234567893';

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');

        $this->dispatch(new CreateCurrency([
            'company_id' => company_id(), 'name' => 'Iranian Rial', 'code' => 'IRR', 'rate' => 1, 'enabled' => 1,
            'symbol_first' => false, 'decimal_mark' => '.', 'thousands_separator' => ',',
        ]));
    }

    // ------------------------------------------------------------------ helpers

    /** Card-to-card has no settings page: only the optional receipt requirement is still a stored setting. */
    protected function enable(array $overrides = []): void
    {
        if (array_key_exists('receipt_required', $overrides)) {
            setting()->set('bank-transfer.receipt_required', $overrides['receipt_required']);
            setting()->save();
        }

        Modules::clearPaymentMethodsCache();
    }

    /**
     * A seller account (Receipts & Payments > Bank accounts) with a card number, shown on invoices.
     * 'enabled' => false leaves it out of the invoice page.
     */
    protected function account(array $overrides = []): Account
    {
        $account = $this->dispatch(new CreateAccount([
            'company_id' => company_id(), 'type' => 'bank', 'name' => 'Card ' . Str::random(4), 'number' => (string) random_int(100000, 999999),
            'currency_code' => 'IRR', 'opening_balance' => 0, 'bank_name' => $overrides['bank_name'] ?? 'ملت', 'enabled' => 1, 'default_account' => 0,
        ]));

        BankDetail::create([
            'company_id' => company_id(), 'account_id' => $account->id, 'kind' => 'bank',
            'holder_name' => $overrides['holder_name'] ?? 'شرکت آزمایشی',
            'card_number' => $overrides['card_number'] ?? self::CARD,
            'iban' => IranianBankingTest::sheba('0120000000004567891234'),
            'show_on_invoice' => $overrides['enabled'] ?? true,
        ]);

        Modules::clearPaymentMethodsCache();

        return $account;
    }

    protected function invoice(float $price = 1500000, ?Contact $contact = null, string $currency = 'IRR'): Document
    {
        $contact = $contact ?: Contact::customer()->first();
        $item = Item::factory()->enabled()->create();

        $invoice = $this->dispatch(new CreateDocument(Document::factory()->invoice()->raw([
            'contact_id' => $contact->id, 'contact_name' => $contact->name, 'contact_email' => $contact->email,
            'currency_code' => $currency, 'currency_rate' => 1, 'status' => 'draft',
            'items' => [['type' => 'invoice', 'item_id' => $item->id, 'name' => $item->name, 'quantity' => '1', 'price' => $price, 'currency' => $currency, 'tax_ids' => []]],
        ])));

        event(new DocumentMarkedSent($invoice));

        return $invoice->fresh();
    }

    protected function submit(Document $invoice, array $fields = [])
    {
        app('url')->defaults(['company_id' => $invoice->company_id]);

        return $this->post(URL::signedRoute('signed.bank-transfer.invoices.submit', [$invoice->id]), array_merge([
            'bank_account_id' => SellerAccounts::cardAccounts($invoice->currency_code)[0]['account_id'],
            'receipt_text' => "انتقال وجه کارت به کارت\nمبلغ: ۵۰۰٬۰۰۰ ریال\nشماره پیگیری: 123456789",
            'amount' => '500000',
        ], $fields));
    }

    protected function approve(Submission $submission, $user = null)
    {
        return $this->loginAs($user)->patch(route('bank-transfer.submissions.approve', $submission->uuid), ['note' => 'بررسی شد']);
    }

    protected function transactions(Document $invoice)
    {
        return Transaction::where('document_id', $invoice->id)->get();
    }

    /** The message raised by the latest request; the flash collection accumulates within a test session. */
    protected function flashMessage(): ?string
    {
        return optional(session('flash_notification'))->last()['message'] ?? null;
    }

    // ---------------------------------------------------------------- accounts

    public function testThereIsNoSettingsOrAccountsPageAnyMore(): void
    {
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('bank-transfer.settings.edit'));
        $this->assertFalse(\Illuminate\Support\Facades\Route::has('bank-transfer.accounts.index'));
        $this->assertTrue(\Illuminate\Support\Facades\Route::has('bank-transfer.submissions.index'));
    }

    public function testMethodIsOfferedOnlyWhileASellerAccountWithACardIsShownOnInvoices(): void
    {
        $this->enable();
        $this->assertArrayNotHasKey('bank-transfer.card', Modules::getPaymentMethods());

        $this->account(['enabled' => false]);
        $this->assertArrayNotHasKey('bank-transfer.card', Modules::getPaymentMethods());

        $shown = $this->account();
        $this->assertArrayHasKey('bank-transfer.card', Modules::getPaymentMethods());

        // Unticking "show on invoice" on the bank accounts page withdraws it again.
        $this->loginAs()->patch(route('cheques.bank-details.update', $shown->id), [
            'kind' => 'bank', 'holder_name' => 'شرکت آزمایشی', 'card_number' => self::CARD, 'show_on_invoice' => '0',
        ])->assertRedirect();
        auth()->logout();

        $this->assertArrayNotHasKey('bank-transfer.card', Modules::getPaymentMethods());
    }

    public function testSignedPageShowsAccountsWithCopyValuesAndEscapesVueSyntax(): void
    {
        $this->enable();
        $this->account(['holder_name' => '{{ constructor.constructor("alert(1)")() }}']);
        $invoice = $this->invoice();

        app('url')->defaults(['company_id' => $invoice->company_id]);
        $html = $this->get(URL::signedRoute('signed.bank-transfer.invoices.show', [$invoice->id]))->assertOk()->json('html');

        $this->assertStringContainsString('data-copy="' . self::CARD . '"', $html);
        $this->assertStringContainsString('6037 9912 3456 7893', $html);
        $this->assertStringContainsString('v-pre', $html);
        $this->assertStringContainsString('data-testid="bank-transfer-form"', $html);
        // Rendered once per payment tab by the portal: ids would be duplicated and break label binding.
        $this->assertDoesNotMatchRegularExpression('/\\sid="/', $html);

        // The card is compiled by Vue at runtime, which does not decode &#039; in attributes:
        // the inline copy handler must not contain it or it becomes a syntax error in the browser.
        preg_match_all('/onclick="([^"]*)"/', $html, $handlers);
        $this->assertNotEmpty($handlers[1]);
        foreach ($handlers[1] as $handler) {
            $this->assertStringNotContainsString('&#039;', $handler);
            $this->assertStringContainsString("getAttribute('data-copy')", $handler);
        }
    }

    // --------------------------------------------------------------- submission

    public function testSubmissionIsPendingKeepsTheReceiptTextAndLeavesInvoiceUnpaid(): void
    {
        $this->enable();
        $this->account();
        $invoice = $this->invoice(1500000);

        $this->submit($invoice)->assertRedirect();

        $submission = Submission::firstOrFail();
        $this->assertSame(Submission::PENDING, $submission->status);
        $this->assertSame('500000.0000', $submission->amount);
        $this->assertStringContainsString('شماره پیگیری: 123456789', $submission->receipt_text);
        $this->assertNull($submission->receipt_path);
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->assertCount(0, $this->transactions($invoice));
        $this->assertSame('sent', $invoice->fresh()->status);
        $this->assertSame(['submitted'], $submission->events()->pluck('event')->all());
    }

    public function testTheCustomerOnlyPastesTheReceiptTextTheRestDefaultsToTheBalance(): void
    {
        $this->enable();
        $this->account();
        $invoice = $this->invoice(1500000);

        app('url')->defaults(['company_id' => $invoice->company_id]);
        $html = $this->get(URL::signedRoute('signed.bank-transfer.invoices.show', [$invoice->id]))->json('html');
        $this->assertStringContainsString('name="receipt_text"', $html);
        $this->assertStringNotContainsString('type="file"', $html);
        $this->assertStringNotContainsString('name="amount"', $html);
        $this->assertStringNotContainsString('name="payer_name"', $html);

        $this->submit($invoice, ['amount' => null])->assertRedirect();

        $submission = Submission::firstOrFail();
        $this->assertSame('1500000.0000', $submission->amount);
        $this->assertSame(now()->toDateString(), $submission->paid_at->toDateString());
        $this->assertSame($invoice->contact_name, $submission->payer_name);
    }

    public function testSeveralCardsArePickedFromBankTilesWithTheFirstShown(): void
    {
        $this->enable();
        $first = $this->account(['bank_name' => 'ملت']);
        $second = $this->account(['bank_name' => 'صادرات', 'card_number' => '6037991234567893']);
        $invoice = $this->invoice();

        app('url')->defaults(['company_id' => $invoice->company_id]);
        $html = $this->get(URL::signedRoute('signed.bank-transfer.invoices.show', [$invoice->id]))->json('html');

        $this->assertSame(2, substr_count($html, 'data-testid="bank-transfer-tile"'));
        $this->assertStringContainsString('aria-pressed="true"', $html);
        // Only the first card picture is visible and it is the default destination.
        $this->assertSame(1, preg_match_all('/data-bt-card="\d+"[^>]*hidden/', $html));
        $ids = array_column(SellerAccounts::cardAccounts('IRR'), 'account_id');
        $this->assertStringContainsString('name="bank_account_id" value="' . $ids[0] . '"', $html);
        $this->assertEqualsCanonicalizing([$first->id, $second->id], $ids);

        // The handlers are inline: no Blade-escaped quotes Vue would choke on.
        preg_match_all('/onclick="([^"]*)"/', $html, $handlers);
        foreach ($handlers[1] as $handler) {
            $this->assertStringNotContainsString('&#039;', $handler);
        }
    }

    public function testJalaliDateAndPersianAmountAreNormalisedOnTheServer(): void
    {
        $this->enable();
        $this->account();
        $invoice = $this->invoice();

        $day = now()->subDays(2);

        $this->submit($invoice, [
            'paid_at' => Jalali::toPersianDigits(Jalali::format($day, 'Y/m/d')),
            'amount' => '۵۰۰٬۰۰۰ ریال',
            'reference' => '۹۸۷۶۵۴۳۲۱',
            'receipt' => null,
        ])->assertRedirect();

        $submission = Submission::firstOrFail();
        $this->assertSame($day->toDateString(), $submission->paid_at->toDateString());
        $this->assertSame('500000.0000', $submission->amount);
        $this->assertSame('987654321', $submission->reference);
    }

    public function testServerRejectsInvalidDeclarations(): void
    {
        $this->withExceptionHandling();
        // Many attempts on one invoice in one minute; the limiter has its own test below.
        $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
        $this->enable();
        $this->account();
        $disabled = $this->account(['enabled' => false]);
        $invoice = $this->invoice(1500000);

        $this->submit($invoice, ['amount' => '1500001']);
        $this->assertSame(trans('bank-transfer::general.refused.exceeds_balance'), $this->flashMessage());

        $this->submit($invoice, ['receipt_text' => ''])->assertSessionHasErrors('receipt_text');
        $this->submit($invoice, ['receipt_text' => str_repeat('x', 2001)])->assertSessionHasErrors('receipt_text');
        $this->submit($invoice, ['paid_at' => now()->addDays(2)->toDateString()])->assertSessionHasErrors('paid_at');
        $this->submit($invoice, ['amount' => '0'])->assertSessionHasErrors('amount');
        $this->submit($invoice, ['amount' => '-5'])->assertSessionHasErrors('amount');

        // An uploaded file is ignored: there is no image upload any more.
        $this->submit($invoice, ['receipt' => UploadedFile::fake()->image('receipt.png')])->assertRedirect();
        $this->assertSame([], Storage::disk('local')->allFiles());
        Submission::query()->delete();

        $this->submit($invoice, ['bank_account_id' => $disabled->id]);
        $this->assertSame(trans('bank-transfer::general.refused.account'), $this->flashMessage());

        $this->assertSame(0, Submission::count());
    }

    public function testDeclarationsAreRateLimitedPerInvoice(): void
    {
        $this->withExceptionHandling();
        $this->enable();
        $this->account();
        $invoice = $this->invoice(1500000);
        $other = $this->invoice(1500000);

        for ($i = 0; $i < 5; $i++) {
            $this->submit($invoice, ['amount' => '1000', 'receipt' => null])->assertRedirect();
        }

        $this->submit($invoice, ['amount' => '1000', 'receipt' => null])->assertStatus(429);
        $this->submit($other, ['amount' => '1000', 'receipt' => null])->assertRedirect();

        // Only the first attempt is recorded: a report waits while another one is pending.
        $this->assertSame(1, Submission::where('document_id', $invoice->id)->count());
    }

    public function testANewReportWaitsUntilThePendingOneIsDecided(): void
    {
        $this->enable();
        $this->account();
        $invoice = $this->invoice(1500000);

        $this->submit($invoice)->assertRedirect();
        $this->submit($invoice, ['receipt_text' => 'گزارش دوباره همان پرداخت']);

        $this->assertSame(1, Submission::count());
        $this->assertSame(trans('bank-transfer::general.refused.pending'), $this->flashMessage());

        app('url')->defaults(['company_id' => $invoice->company_id]);
        $html = $this->get(URL::signedRoute('signed.bank-transfer.invoices.show', [$invoice->id]))->json('html');
        $this->assertStringNotContainsString('data-testid="bank-transfer-form"', $html);
        $this->assertStringContainsString(trans('bank-transfer::general.refused.pending'), $html);

        $page = $this->get(URL::signedRoute('signed.invoices.show', [$invoice->id]))->getContent();
        $this->assertStringContainsString('data-testid="ci-pending-request"', $page);
        // The status shows the review, in the warning colour.
        $this->assertMatchesRegularExpression('/si-pill--warning ci-status--pending_review" data-testid="ci-status">' . preg_quote(trans('customer_invoice.statuses.pending_review'), '/') . '</', $page);

        // Once rejected, the customer can report again.
        $this->loginAs()->patch(route('bank-transfer.submissions.reject', Submission::firstOrFail()->uuid), ['note' => 'رسید ناخوانا']);
        auth()->logout();

        $this->submit($invoice, ['receipt_text' => 'رسید خوانا با شماره پیگیری 55555'])->assertRedirect();
        $this->assertSame(2, Submission::count());
    }

    // -------------------------------------------------------------------- review

    public function testApprovalRecordsExactlyOnceWithHistory(): void
    {
        $this->enable();
        $this->account();
        $invoice = $this->invoice(1500000);
        $this->submit($invoice);
        $submission = Submission::firstOrFail();

        $this->approve($submission)->assertRedirect(route('bank-transfer.submissions.show', $submission->uuid));

        $submission->refresh();
        $this->assertSame(Submission::APPROVED, $submission->status);
        $this->assertSame($this->user->id, $submission->reviewed_by);
        $this->assertNotNull($submission->reviewed_at);

        $transactions = $this->transactions($invoice);
        $this->assertCount(1, $transactions);
        $this->assertEquals(500000, $transactions[0]->amount);
        // The money lands in the seller account the customer paid to.
        $this->assertSame((int) $submission->bank_account_id, (int) $transactions[0]->account_id);
        $this->assertSame('seller_account', $submission->account_snapshot['source']);
        $this->assertSame('bank-transfer.card', $transactions[0]->payment_method);
        $this->assertSame($submission->transaction_id, $transactions[0]->id);
        $this->assertSame('partial', $invoice->fresh()->status);

        // Repeating the approval (double click, second reviewer) records nothing.
        $this->approve($submission);
        $this->assertCount(1, $this->transactions($invoice));
        $this->assertSame(trans('bank-transfer::general.review_refused.already_approved'), $this->flashMessage());

        // An approved report cannot be rejected afterwards.
        $this->loginAs()->patch(route('bank-transfer.submissions.reject', $submission->uuid), ['note' => 'اشتباه']);
        $this->assertSame(Submission::APPROVED, $submission->fresh()->status);

        $events = $submission->events()->get();
        $this->assertSame(['submitted', 'approved'], $events->pluck('event')->all());
        $this->assertSame($this->user->id, $events[1]->user_id);
        $this->assertNotNull($events[1]->created_at);
    }

    public function testRejectionRequiresANoteAndNeverRecords(): void
    {
        $this->withExceptionHandling();
        $this->enable();
        $this->account();
        $invoice = $this->invoice();
        $this->submit($invoice);
        $submission = Submission::firstOrFail();

        $this->loginAs()->patch(route('bank-transfer.submissions.reject', $submission->uuid), ['note' => ''])->assertSessionHasErrors('note');
        $this->assertSame(Submission::PENDING, $submission->fresh()->status);

        $this->loginAs()->patch(route('bank-transfer.submissions.reject', $submission->uuid), ['note' => 'رسید خوانا نیست'])->assertRedirect();

        $this->assertSame(Submission::REJECTED, $submission->fresh()->status);
        $this->assertSame('رسید خوانا نیست', $submission->fresh()->review_note);
        $this->assertCount(0, $this->transactions($invoice));

        $this->approve($submission);
        $this->assertSame(Submission::REJECTED, $submission->fresh()->status);
        $this->assertCount(0, $this->transactions($invoice));
    }

    public function testApprovalIsRefusedWhenTheBalanceNoLongerCoversIt(): void
    {
        $this->enable();
        $this->account();
        $invoice = $this->invoice(1500000);
        $this->submit($invoice, ['amount' => '1500000']);
        $submission = Submission::firstOrFail();

        // The invoice is partly settled by another payment before review.
        $this->dispatch(new CreateBankingDocumentTransaction($invoice->fresh(), [
            'type' => 'income', 'number' => 'CASH-1', 'amount' => 100000, 'currency_code' => 'IRR', 'currency_rate' => 1,
            'account_id' => setting('default.account'), 'payment_method' => 'offline-payments.cash.1',
        ]));

        $this->approve($submission);

        $this->assertSame(Submission::PENDING, $submission->fresh()->status);
        $this->assertCount(1, $this->transactions($invoice));
        $this->assertSame(trans('bank-transfer::general.review_refused.exceeds_balance'), $this->flashMessage());
        $this->assertSame(['submitted', 'approve_refused'], $submission->events()->pluck('event')->all());
    }

    public function testCustomersCannotReview(): void
    {
        $this->withExceptionHandling();
        $this->enable();
        $this->account();
        $invoice = $this->invoice();
        $this->submit($invoice);
        $submission = Submission::firstOrFail();

        $customer = Contact::customer()->first()->user;
        $response = $this->approve($submission, $customer);

        $this->assertContains($response->status(), [302, 403]);
        $this->assertSame(Submission::PENDING, $submission->fresh()->status);
        $this->assertCount(0, $this->transactions($invoice));
    }

    // ------------------------------------------------------------------ receipts

    public function testReceiptIsOnlyVisibleToItsInvoiceAndReviewers(): void
    {
        $this->withExceptionHandling();
        $this->enable();
        $this->account();

        $owner = Contact::customer()->first();
        $other = $this->dispatch(new CreateContact([
            'type' => 'customer', 'name' => 'Other', 'email' => 'other-bt@example.test', 'currency_code' => 'IRR',
            'password' => '123456', 'password_confirmation' => '123456', 'company_id' => company_id(), 'enabled' => '1', 'create_user' => 'true',
        ]));

        $invoice = $this->invoice(1500000, $owner);
        $this->submit($invoice);
        $submission = Submission::firstOrFail();

        // Declarations made before receipts became text still carry a stored image.
        $path = 'bank-transfer/receipts/' . company_id() . '/' . $submission->uuid . '.png';
        Storage::disk('local')->put($path, UploadedFile::fake()->image('receipt.png')->get());
        $submission->forceFill(['receipt_path' => $path, 'receipt_mime' => 'image/png', 'receipt_size' => 100])->save();

        $this->loginAs($owner->user)->get(route('portal.bank-transfer.submissions.receipt', $submission->uuid))
            ->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('X-Content-Type-Options', 'nosniff');

        $this->loginAs($other->user)->get(route('portal.bank-transfer.submissions.receipt', $submission->uuid))->assertForbidden();

        $this->loginAs()->get(route('bank-transfer.submissions.receipt', $submission->uuid))->assertOk();

        auth()->logout();
        app('url')->defaults(['company_id' => company_id()]);
        $signed = URL::temporarySignedRoute('signed.bank-transfer.submissions.receipt', now()->addMinutes(30), [$submission->uuid]);

        $this->get($signed)->assertOk();
        $this->get(str_replace($submission->uuid, (string) Str::uuid(), $signed))->assertForbidden();

        $this->travel(31)->minutes();
        $this->get($signed)->assertForbidden();
    }
}
