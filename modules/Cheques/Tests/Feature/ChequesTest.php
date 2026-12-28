<?php

namespace Modules\Cheques\Tests\Feature;

use App\Jobs\Banking\CreateAccount;
use App\Jobs\Banking\DeleteTransaction;
use App\Jobs\Document\CreateDocument;
use App\Models\Banking\Account;
use App\Models\Document\Document;
use Illuminate\Support\Facades\Notification;
use Modules\Cheques\Jobs\ApplyOperation;
use Modules\Cheques\Jobs\CreateChequeBook;
use Modules\Cheques\Jobs\CreateVoucher;
use Modules\Cheques\Jobs\DeleteVoucher;
use Modules\Cheques\Jobs\UndoOperation;
use Modules\Cheques\Jobs\VoidLeaf;
use Modules\Cheques\Models\Cheque;
use Modules\Cheques\Models\ChequeLeaf;
use Modules\Cheques\Models\IntermediateAccount;
use Modules\Cheques\Models\Voucher;
use Modules\Cheques\Notifications\ChequesDue;
use Modules\Cheques\Support\IntermediateAccounts;
use Tests\Feature\FeatureTestCase;

class ChequesTest extends FeatureTestCase
{
    protected Account $bank;

    protected function setUp(): void
    {
        parent::setUp();

        $this->loginAs();

        $this->bank = $this->dispatch(new CreateAccount([
            'company_id' => company_id(),
            'type' => 'bank',
            'name' => 'Bank Melli',
            'number' => '0101',
            'currency_code' => default_currency(),
            'opening_balance' => 0,
            'bank_name' => 'Melli',
            'enabled' => 1,
            'default_account' => 0,
        ]));
    }

    // ------------------------------------------------------------------ A-01

    public function testItShouldCreateIntermediateAccountsOnInstall()
    {
        foreach (IntermediateAccount::ROLES as $role) {
            $this->assertTrue(IntermediateAccount::where('role', $role)->where('currency_code', default_currency())->exists(), $role);
        }
    }

    public function testReinstallShouldRestorePermissionsWhenTablesExist()
    {
        (new class { use \App\Traits\Permissions; })->detachPermissionsFromAdminRoles(['cheques-cheques' => 'r,u']);
        $this->user->flushCache();

        $this->assertFalse($this->user->fresh()->can('read-cheques-cheques'));

        // A MySQL install that stopped half way: only the first table exists and the
        // migration is not recorded, so migrating again must skip the existing table
        \DB::table('migrations')->where('migration', 'like', '%cheques_v100%')->delete();

        foreach (['cheque_operations', 'cheques', 'cheque_voucher_transactions', 'cheque_voucher_documents', 'cheque_vouchers', 'cheque_leaves', 'cheque_books', 'cheque_intermediate_accounts'] as $table) {
            \Schema::drop($table);
        }

        (new \Modules\Cheques\Listeners\FinishInstallation)->handle(new \App\Events\Module\Installed('cheques', company_id(), 'fa-IR'));

        $this->assertTrue($this->user->fresh()->can('read-cheques-cheques'));
        $this->assertTrue(\Schema::hasTable('cheque_operations'));
        $this->assertTrue(\Schema::hasTable('cheque_intermediate_accounts'));
    }

    public function testIndexNamesShouldFitMysqlLimitWithTablePrefix()
    {
        $indexes = \DB::select("select name from sqlite_master where type = 'index' and tbl_name like 'cheque%' and name not like 'sqlite_%'");

        $this->assertNotEmpty($indexes);

        foreach ($indexes as $index) {
            // MySQL allows 64 characters; leave room for a table prefix such as "uty_"
            $this->assertLessThanOrEqual(54, strlen($index->name), $index->name);
        }
    }

    // ------------------------------------------------------------------ R-01..R-07

    public function testReceiptWithChequeShouldSettleInvoiceAndKeepChequeInHand()
    {
        $invoice = $this->createInvoice();

        $voucher = $this->receipt($invoice, ['cheques' => [$this->chequeRow($invoice->amount)]]);

        $cheque = $voucher->cheques->first();

        $this->assertEquals('paid', $invoice->fresh()->status);
        $this->assertEquals(Cheque::IN_HAND, $cheque->status);
        $this->assertEquals($voucher->account_id, $cheque->location_account_id);
        $this->assertBalance(IntermediateAccount::RECEIVABLE, $invoice->amount);
        $this->assertCount(1, $cheque->operations);
    }

    public function testReceiptShouldSplitOverSeveralInvoicesOldestFirst()
    {
        $first = $this->createInvoice(['due_at' => now()->subDays(10)->toDateTimeString()]);
        $second = $this->createInvoice(['contact_id' => $first->contact_id, 'due_at' => now()->toDateTimeString()]);

        $cash = 5;
        $cheque_amount = round($first->amount + $second->amount - $cash, 2);

        $voucher = $this->dispatch(new CreateVoucher($this->voucherRequest('receipt', $first->contact_id, [
            'cash_amount' => $cash,
            'documents' => [['document_id' => $second->id], ['document_id' => $first->id]],
            'cheques' => [$this->chequeRow($cheque_amount)],
        ])));

        $this->assertEquals('paid', $first->fresh()->status);
        $this->assertEquals('paid', $second->fresh()->status);
        $this->assertCount(2, $voucher->allocations);
        $this->assertEquals(round($first->amount + $second->amount, 2), round($voucher->total, 2));
    }

    public function testSurplusShouldBeBookedAsAdvance()
    {
        $invoice = $this->createInvoice();

        $voucher = $this->receipt($invoice, ['cheques' => [$this->chequeRow($invoice->amount + 100)]]);

        $this->assertEquals('paid', $invoice->fresh()->status);
        $this->assertEquals(1, $voucher->voucher_transactions()->whereNull('document_id')->count());
        $this->assertBalance(IntermediateAccount::RECEIVABLE, $invoice->amount + 100);
    }

    public function testDiscountShouldCloseInvoiceWithoutChangingCashBoxBalance()
    {
        $invoice = $this->createInvoice();
        $cash_box = Account::find(setting('default.account'));
        $before = $cash_box->balance;

        $this->receipt($invoice, ['cash_amount' => round($invoice->amount - 10, 2), 'discount' => 10]);

        $this->assertEquals('paid', $invoice->fresh()->status);
        $this->assertEqualsWithDelta($before + $invoice->amount - 10, $cash_box->fresh()->balance, 0.01);
    }

    public function testMixedReceiptWithTransfer()
    {
        $invoice = $this->createInvoice();
        $half = round($invoice->amount / 2, 2);

        $this->receipt($invoice, [
            'transfer_amount' => $half,
            'transfer_account_id' => $this->bank->id,
            'transfer_reference' => 'TRX-1',
            'cheques' => [$this->chequeRow(round($invoice->amount - $half, 2))],
        ]);

        $this->assertEquals('paid', $invoice->fresh()->status);
        $this->assertEqualsWithDelta($half, $this->bank->fresh()->balance, 0.01);
    }

    public function testDuplicateVoucherNumberShouldBeRejected()
    {
        $invoice = $this->createInvoice();
        $this->receipt($invoice, ['number' => 'RCV-TEST', 'cash_amount' => 1]);

        $this->expectException(\Exception::class);

        $this->receipt($invoice, ['number' => 'RCV-TEST', 'cash_amount' => 1]);
    }

    public function testInvalidSayadIdShouldBeRejected()
    {
        $invoice = $this->createInvoice();

        $this->expectException(\Exception::class);

        $this->receipt($invoice, ['cheques' => [$this->chequeRow($invoice->amount, ['sayad_id' => '123'])]]);
    }

    // ------------------------------------------------------------------ C-01..C-03

    public function testDepositAndClearShouldMoveMoneyToBank()
    {
        [$invoice, $cheque] = $this->receivedCheque();

        $this->operate($cheque, Cheque::OP_DEPOSIT, $this->bank->id);

        $this->assertEquals(Cheque::DEPOSITED, $cheque->fresh()->status);
        $this->assertBalance(IntermediateAccount::RECEIVABLE, 0);
        $this->assertBalance(IntermediateAccount::IN_COLLECTION, $cheque->amount);

        $this->operate($cheque->fresh(), Cheque::OP_CLEAR);

        $this->assertEquals(Cheque::CLEARED, $cheque->fresh()->status);
        $this->assertBalance(IntermediateAccount::IN_COLLECTION, 0);
        $this->assertEqualsWithDelta($cheque->amount, $this->bank->fresh()->balance, 0.01);
        $this->assertCount(3, $cheque->fresh()->operations);
    }

    public function testBounceThenRefundShouldReopenInvoice()
    {
        [$invoice, $cheque] = $this->receivedCheque();

        $this->operate($cheque, Cheque::OP_DEPOSIT, $this->bank->id);
        $this->operate($cheque->fresh(), Cheque::OP_BOUNCE);

        $this->assertEquals(Cheque::BOUNCED, $cheque->fresh()->status);
        $this->assertBalance(IntermediateAccount::PROTESTED, $cheque->amount);
        $this->assertEquals('paid', $invoice->fresh()->status);

        $this->operate($cheque->fresh(), Cheque::OP_REFUND);

        $this->assertEquals(Cheque::REFUNDED, $cheque->fresh()->status);
        $this->assertBalance(IntermediateAccount::PROTESTED, 0);
        $this->assertBalance(IntermediateAccount::RECEIVABLE, 0);
        $this->assertNotEquals('paid', $invoice->fresh()->status);
    }

    public function testBouncedChequeCanBeDepositedAgain()
    {
        [, $cheque] = $this->receivedCheque();

        $this->operate($cheque, Cheque::OP_DEPOSIT, $this->bank->id);
        $this->operate($cheque->fresh(), Cheque::OP_BOUNCE);
        $this->operate($cheque->fresh(), Cheque::OP_DEPOSIT, $this->bank->id);
        $this->operate($cheque->fresh(), Cheque::OP_CLEAR);

        $this->assertEquals(Cheque::CLEARED, $cheque->fresh()->status);
        $this->assertBalance(IntermediateAccount::PROTESTED, 0);
        $this->assertBalance(IntermediateAccount::IN_COLLECTION, 0);
        $this->assertEqualsWithDelta($cheque->amount, $this->bank->fresh()->balance, 0.01);
    }

    public function testCashChequeShouldGoStraightToAccount()
    {
        [, $cheque] = $this->receivedCheque();

        $this->operate($cheque, Cheque::OP_CASH, $this->bank->id);

        $this->assertEquals(Cheque::CASHED, $cheque->fresh()->status);
        $this->assertBalance(IntermediateAccount::RECEIVABLE, 0);
        $this->assertEqualsWithDelta($cheque->amount, $this->bank->fresh()->balance, 0.01);
    }

    public function testRefundInHandChequeShouldReopenInvoice()
    {
        [$invoice, $cheque] = $this->receivedCheque();

        $this->operate($cheque, Cheque::OP_REFUND);

        $this->assertEquals(Cheque::REFUNDED, $cheque->fresh()->status);
        $this->assertBalance(IntermediateAccount::RECEIVABLE, 0);
        $this->assertNotEquals('paid', $invoice->fresh()->status);
    }

    // ------------------------------------------------------------------ C-10

    public function testInvalidTransitionShouldBeRejected()
    {
        [, $cheque] = $this->receivedCheque();

        $this->expectException(\Exception::class);

        $this->operate($cheque, Cheque::OP_CLEAR);
    }

    public function testIssuedOperationOnReceivedChequeShouldBeRejected()
    {
        [, $cheque] = $this->receivedCheque();

        $this->expectException(\Exception::class);

        $this->operate($cheque, Cheque::OP_CLEAR_ISSUED);
    }

    // ------------------------------------------------------------------ C-04, C-05

    public function testSpendAndReturnFromSpend()
    {
        [, $cheque] = $this->receivedCheque();
        $bill = $this->createBill();

        $payment = $this->dispatch(new CreateVoucher($this->voucherRequest('payment', $bill->contact_id, [
            'documents' => [['document_id' => $bill->id]],
            'spent_cheque_ids' => [$cheque->id],
        ])));

        $cheque->refresh();
        $this->assertEquals(Cheque::SPENT, $cheque->status);
        $this->assertEquals($bill->contact_id, $cheque->holder_contact_id);
        $this->assertBalance(IntermediateAccount::RECEIVABLE, 0);
        $this->assertContains($bill->fresh()->status, ['paid', 'partial']);

        $this->operate($cheque, Cheque::OP_RETURN_FROM_SPEND);

        $cheque->refresh();
        $this->assertEquals(Cheque::IN_HAND, $cheque->status);
        $this->assertNull($cheque->holder_contact_id);
        $this->assertBalance(IntermediateAccount::RECEIVABLE, $cheque->amount);
        $this->assertEquals('received', $bill->fresh()->status);
        $this->assertEquals(0, $payment->voucher_transactions()->count());
    }

    // ------------------------------------------------------------------ K, P, C-07, C-08

    public function testChequeBookShouldCreateLeaves()
    {
        $book = $this->createBook(5);

        $this->assertCount(5, $book->leaves);
        $this->assertEquals('000120', $book->leaves->first()->serial_number);
        $this->assertEquals('000124', $book->serial_end);
        $this->assertEquals('1111222233334444', $book->leaves->first()->sayad_id);
    }

    public function testIssuedChequeLifecycle()
    {
        $bill = $this->createBill();
        $leaf = $this->createBook(3)->leaves->first();

        $voucher = $this->dispatch(new CreateVoucher($this->voucherRequest('payment', $bill->contact_id, [
            'documents' => [['document_id' => $bill->id]],
            'issued_cheques' => [['leaf_id' => $leaf->id, 'amount' => $bill->amount, 'due_at' => now()->addMonth()->toDateString()]],
        ])));

        $cheque = $voucher->cheques->first();

        $this->assertEquals('paid', $bill->fresh()->status);
        $this->assertEquals(Cheque::OUTSTANDING, $cheque->status);
        $this->assertEquals(ChequeLeaf::USED, $leaf->fresh()->status);
        $this->assertBalance(IntermediateAccount::PAYABLE, -$bill->amount);

        $this->operate($cheque, Cheque::OP_CLEAR_ISSUED);

        $this->assertEquals(Cheque::CLEARED, $cheque->fresh()->status);
        $this->assertBalance(IntermediateAccount::PAYABLE, 0);
        $this->assertEqualsWithDelta(-$bill->amount, $this->bank->fresh()->balance, 0.01);
    }

    public function testRefundIssuedChequeShouldReopenBillAndVoidLeaf()
    {
        $bill = $this->createBill();
        $leaf = $this->createBook(1)->leaves->first();

        $voucher = $this->dispatch(new CreateVoucher($this->voucherRequest('payment', $bill->contact_id, [
            'documents' => [['document_id' => $bill->id]],
            'issued_cheques' => [['leaf_id' => $leaf->id, 'amount' => $bill->amount, 'due_at' => now()->addMonth()->toDateString()]],
        ])));

        $this->operate($voucher->cheques->first(), Cheque::OP_REFUND_ISSUED);

        $this->assertEquals('received', $bill->fresh()->status);
        $this->assertEquals(ChequeLeaf::VOID, $leaf->fresh()->status);
        $this->assertBalance(IntermediateAccount::PAYABLE, 0);
    }

    public function testUsedLeafCannotBeIssuedTwice()
    {
        $bill = $this->createBill();
        $leaf = $this->createBook(1)->leaves->first();
        $this->dispatch(new VoidLeaf($leaf));

        $this->expectException(\Exception::class);

        $this->dispatch(new CreateVoucher($this->voucherRequest('payment', $bill->contact_id, [
            'issued_cheques' => [['leaf_id' => $leaf->id, 'amount' => 10, 'due_at' => now()->toDateString()]],
        ])));
    }

    // ------------------------------------------------------------------ A-03

    public function testUndoDepositShouldRestoreBalances()
    {
        [, $cheque] = $this->receivedCheque();

        $this->operate($cheque, Cheque::OP_DEPOSIT, $this->bank->id);
        $this->dispatch(new UndoOperation($cheque->fresh()));

        $cheque->refresh();
        $this->assertEquals(Cheque::IN_HAND, $cheque->status);
        $this->assertBalance(IntermediateAccount::RECEIVABLE, $cheque->amount);
        $this->assertBalance(IntermediateAccount::IN_COLLECTION, 0);
        $this->assertCount(1, $cheque->operations);
    }

    public function testDeleteVoucherShouldReverseEverything()
    {
        [$invoice, $cheque] = $this->receivedCheque();

        $this->dispatch(new DeleteVoucher($cheque->voucher));

        $this->assertNotEquals('paid', $invoice->fresh()->status);
        $this->assertNull(Cheque::find($cheque->id));
        $this->assertBalance(IntermediateAccount::RECEIVABLE, 0);
    }

    public function testDeleteVoucherShouldBeBlockedAfterLaterOperations()
    {
        [, $cheque] = $this->receivedCheque();

        $this->operate($cheque, Cheque::OP_DEPOSIT, $this->bank->id);

        $this->expectException(\Exception::class);

        $this->dispatch(new DeleteVoucher($cheque->voucher->fresh()));
    }

    public function testCoreShouldNotDeleteModuleTransactions()
    {
        [, $cheque] = $this->receivedCheque();

        $transaction = $cheque->voucher_transactions()->first()->transaction;

        $this->expectException(\Exception::class);

        $this->dispatch(new DeleteTransaction($transaction));
    }

    // ------------------------------------------------------------------ M-07

    public function testReminderShouldNotifyAboutDueCheques()
    {
        Notification::fake();

        $invoice = $this->createInvoice();
        $this->receipt($invoice, ['cheques' => [$this->chequeRow($invoice->amount, ['due_at' => now()->addDay()->toDateString()])]]);

        $this->artisan('reminder:cheque')->assertExitCode(0);

        Notification::assertSentTo($this->user, ChequesDue::class);
    }

    // ------------------------------------------------------------------ HTTP / UI

    public function testPagesShouldLoad()
    {
        [, $cheque] = $this->receivedCheque();
        $book = $this->createBook(2);

        foreach ([
            route('cheques.process'),
            route('cheques.vouchers.index', ['type' => 'receipt']),
            route('cheques.vouchers.index', ['type' => 'payment']),
            route('cheques.vouchers.create', ['type' => 'receipt']),
            route('cheques.vouchers.create', ['type' => 'receipt', 'contact_id' => $cheque->contact_id]),
            route('cheques.vouchers.create', ['type' => 'payment', 'contact_id' => $cheque->contact_id]),
            route('cheques.vouchers.show', $cheque->voucher_id),
            route('cheques.cheques.index'),
            route('cheques.cheques.index', ['direction' => 'issued']),
            route('cheques.cheques.index', ['status' => 'in_hand', 'q' => $cheque->number, 'due_from' => now()->subYear()->toDateString()]),
            route('cheques.cheques.show', $cheque->id),
            route('cheques.cheques.search'),
            route('cheques.cheques.print'),
            route('cheques.cheque-books.index'),
            route('cheques.cheque-books.create'),
            route('cheques.cheque-books.show', $book->id),
            route('cheques.bank-details.index'),
            route('cheques.bank-details.edit', $this->bank->id),
            route('cheques.overview'),
            route('cheques.overview', ['tab' => 'cash']),
            route('cheques.overview', ['tab' => 'contacts']),
            route('cheques.overview', ['tab' => 'received']),
            route('cheques.overview', ['tab' => 'issued']),
        ] as $url) {
            $this->get($url)->assertStatus(200);
        }

        $this->get(route('cheques.cheques.search', ['q' => $cheque->number]))
            ->assertRedirect(route('cheques.cheques.show', $cheque->id));
    }

    public function testItShouldStoreReceiptAndOperateOverHttp()
    {
        $invoice = $this->createInvoice();

        $this->post(route('cheques.vouchers.store'), $this->voucherRequest('receipt', $invoice->contact_id, [
            'documents' => [['document_id' => $invoice->id]],
            'cheques' => [$this->chequeRow($invoice->amount)],
        ]))->assertRedirect();

        $this->assertFlashLevel('success');

        $cheque = Cheque::latest('id')->first();

        $this->post(route('cheques.cheques.operate', $cheque->id), [
            'type' => Cheque::OP_DEPOSIT,
            'operated_at' => now()->toDateString(),
            'account_id' => $this->bank->id,
        ])->assertRedirect(route('cheques.cheques.show', $cheque->id));

        $this->assertEquals(Cheque::DEPOSITED, $cheque->fresh()->status);

        $this->post(route('cheques.cheques.undo', $cheque->id))->assertRedirect();
        $this->assertEquals(Cheque::IN_HAND, $cheque->fresh()->status);
    }

    public function testItShouldAcceptJalaliDatesOverHttp()
    {
        $invoice = $this->createInvoice();

        $this->post(route('cheques.vouchers.store'), $this->voucherRequest('receipt', $invoice->contact_id, [
            'paid_at' => '1405/07/04',
            'documents' => [['document_id' => $invoice->id]],
            'cheques' => [$this->chequeRow($invoice->amount, ['due_at' => '۱۴۰۵/۰۸/۰۱'])],
        ]))->assertRedirect();

        $this->assertFlashLevel('success');

        $cheque = Cheque::latest('id')->first();

        $this->assertSame('2026-10-23', $cheque->due_at->toDateString());
        $this->assertSame('2026-09-26', $cheque->voucher->paid_at->toDateString());

        $this->post(route('cheques.cheques.operate', $cheque->id), [
            'type' => Cheque::OP_DEPOSIT,
            'operated_at' => '1405/07/05',
            'account_id' => $this->bank->id,
        ])->assertRedirect();

        $this->assertSame('2026-09-27', $cheque->fresh()->last_operation->operated_at->toDateString());

        $this->get(route('cheques.cheques.index', ['due_from' => '1405/08/01', 'due_to' => '1405/08/01']))
            ->assertStatus(200)
            ->assertSee($cheque->number)
            ->assertSee('1405/08/01');
    }

    public function testFormsShouldFollowTheCalendarSetting()
    {
        $invoice = $this->createInvoice();
        $url = route('cheques.vouchers.create', ['type' => 'receipt', 'contact_id' => $invoice->contact_id]);

        setting()->set('localisation.calendar', 'jalali');
        \App\Utilities\Jalali::forget();

        $this->get($url)->assertStatus(200)
            ->assertSee(company_date_input(now()))
            ->assertSee('if (! true)', false);

        setting()->set('localisation.calendar', 'gregorian');
        \App\Utilities\Jalali::forget();

        $this->get($url)->assertStatus(200)
            ->assertSee(now()->toDateString())
            ->assertSee('if (! false)', false);

        \App\Utilities\Jalali::forget();
    }

    public function testItShouldUpdateBankDetails()
    {
        $this->patch(route('cheques.bank-details.update', $this->bank->id), [
            'kind' => 'bank',
            'account_type' => 'current',
            'iban' => '050170000000123456789012', // check digits are validated
            'card_number' => '6037991234567893',
            'blocked_amount' => 8500000,
            'holder_name' => 'Test Co',
        ])->assertRedirect(route('cheques.bank-details.index'));

        $this->assertDatabaseHas('cheque_bank_details', [
            'account_id' => $this->bank->id,
            'iban' => 'IR050170000000123456789012',
            'account_type' => 'current',
        ]);
    }

    public function testItShouldExportCheques()
    {
        $this->receivedCheque();

        \Maatwebsite\Excel\Facades\Excel::fake();

        $this->get(route('cheques.cheques.export'))->assertStatus(200);

        \Maatwebsite\Excel\Facades\Excel::assertDownloaded('cheques-received.xlsx');
    }

    // ------------------------------------------------------------------ helpers

    protected function createInvoice(array $attributes = []): Document
    {
        $request = Document::factory()->invoice()->items()->raw(array_merge(['status' => 'sent'], $attributes));

        if (! empty($attributes['contact_id'])) {
            $contact = \App\Models\Common\Contact::find($attributes['contact_id']);
            $request['contact_id'] = $contact->id;
            $request['contact_name'] = $contact->name;
        }

        return $this->dispatch(new CreateDocument($request));
    }

    protected function createBill(): Document
    {
        $request = Document::factory()->bill()->items()->raw(['status' => 'received']);

        return $this->dispatch(new CreateDocument($request));
    }

    protected function createBook(int $count)
    {
        return $this->dispatch(new CreateChequeBook([
            'account_id' => $this->bank->id,
            'serial_start' => '000120',
            'leaves_count' => $count,
            'received_at' => now()->toDateString(),
            'sayad_ids' => "1111222233334444\n1111222233334445",
        ]))->load('leaves');
    }

    protected function receivedCheque(): array
    {
        $invoice = $this->createInvoice();

        $voucher = $this->receipt($invoice, ['cheques' => [$this->chequeRow($invoice->amount)]]);

        return [$invoice, $voucher->cheques->first()];
    }

    protected function receipt(Document $invoice, array $values): Voucher
    {
        return $this->dispatch(new CreateVoucher($this->voucherRequest('receipt', $invoice->contact_id, array_merge([
            'documents' => [['document_id' => $invoice->id]],
        ], $values))));
    }

    protected function voucherRequest(string $type, $contact_id, array $values = []): array
    {
        return array_merge([
            'type' => $type,
            'kind' => $type === 'receipt' ? 'from_customer' : 'to_vendor',
            'contact_id' => $contact_id,
            'paid_at' => now()->toDateString(),
            'account_id' => setting('default.account'),
            'currency_code' => default_currency(),
            'currency_rate' => 1,
        ], $values);
    }

    protected function chequeRow($amount, array $values = []): array
    {
        return array_merge([
            'number' => (string) $this->faker->unique()->numberBetween(100000, 999999),
            'sayad_id' => '1234567890123456',
            'amount' => round($amount, 2),
            'due_at' => now()->addMonth()->toDateString(),
            'bank_name' => 'Saderat',
            'branch_code' => '468',
            'owner_name' => 'Customer',
        ], $values);
    }

    protected function operate(Cheque $cheque, string $type, $account_id = null)
    {
        return $this->dispatch(new ApplyOperation($cheque, [
            'type' => $type,
            'operated_at' => now()->toDateString(),
            'account_id' => $account_id,
        ]));
    }

    protected function assertBalance(string $role, $expected): void
    {
        $account = IntermediateAccounts::get($role);

        $this->assertEqualsWithDelta((float) $expected, (float) Account::find($account->id)->balance, 0.01, $role);
    }
}
