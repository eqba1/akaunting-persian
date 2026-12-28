<?php

namespace Tests\Feature\Commands;

use App\Utilities\DisplayScale;
use App\Utilities\Toman;
use Illuminate\Support\Facades\DB;
use Tests\Feature\FeatureTestCase;

class ConvertToTomanTest extends FeatureTestCase
{
    private function books(string $default, float $rial, float $toman): array
    {
        $id = $this->company->id;
        DB::table('currencies')->where('company_id', $id)->delete();

        foreach (['IRR' => $rial, 'IRT' => $toman] as $code => $rate) {
            DB::table('currencies')->insert(['company_id' => $id, 'name' => $code, 'code' => $code, 'rate' => $rate, 'enabled' => 1,
                'precision' => 0, 'symbol' => $code, 'symbol_first' => 1, 'decimal_mark' => '.', 'thousands_separator' => ',']);
        }

        DB::table('settings')->where('company_id', $id)->where('key', 'default.currency')->update(['value' => $default]);
        DB::table('items')->insert(['company_id' => $id, 'name' => 'i', 'sale_price' => 5000, 'purchase_price' => null, 'enabled' => 1, 'type' => 'product']);

        $account = DB::table('accounts')->insertGetId(['company_id' => $id, 'name' => 'rial', 'number' => '9', 'currency_code' => 'IRR',
            'opening_balance' => 1000, 'enabled' => 1, 'type' => 'bank']);
        $documents = [];

        foreach (['IRR' => $rial, 'IRT' => $toman] as $code => $rate) {
            $documents[$code] = DB::table('documents')->insertGetId(['company_id' => $id, 'type' => 'invoice', 'document_number' => $code, 'status' => 'sent',
                'issued_at' => now(), 'due_at' => now(), 'amount' => 20000, 'currency_code' => $code, 'currency_rate' => $rate, 'category_id' => 1,
                'contact_id' => 1, 'contact_name' => 'c', 'discount_type' => 'fixed', 'discount_rate' => 100]);
            DB::table('document_items')->insert(['company_id' => $id, 'type' => 'invoice', 'document_id' => $documents[$code], 'name' => 'i',
                'quantity' => 2, 'price' => 10000, 'total' => 20000, 'tax' => 0, 'discount_type' => 'percentage', 'discount_rate' => 10]);
        }

        DB::table('transactions')->insert(['company_id' => $id, 'type' => 'income', 'number' => 't', 'paid_at' => now(), 'amount' => 3000, 'currency_code' => 'IRR',
            'currency_rate' => $rial, 'account_id' => $account, 'document_id' => $documents['IRR'], 'category_id' => 1, 'payment_method' => 'x']);

        return [$account, $documents];
    }

    private function row(string $table, int $id): object
    {
        return DB::table($table)->find($id);
    }

    public function testRialCompanyBecomesATomanCompany(): void
    {
        [$account, $documents] = $this->books('IRR', 1, 0.1);

        $this->artisan('currency:to-toman', ['company' => $this->company->id])->expectsOutputToContain('Dry run')->assertExitCode(0);
        $this->assertEquals(20000, $this->row('documents', $documents['IRR'])->amount);
        $this->assertSame('IRR', $this->row('accounts', $account)->currency_code);

        $this->artisan('currency:to-toman', ['company' => $this->company->id, '--force' => true])->assertExitCode(0);

        $rial = $this->row('documents', $documents['IRR']);
        $this->assertEquals([2000, 'IRT', 1, 10], [$rial->amount, $rial->currency_code, $rial->currency_rate, $rial->discount_rate]);
        $toman = $this->row('documents', $documents['IRT']);
        $this->assertEquals([20000, 'IRT', 1, 100], [$toman->amount, $toman->currency_code, $toman->currency_rate, $toman->discount_rate]);

        $line = DB::table('document_items')->where('document_id', $documents['IRR'])->first();
        $this->assertEquals([1000, 2000, 2, 10], [$line->price, $line->total, $line->quantity, $line->discount_rate]);
        $this->assertEquals(10000, DB::table('document_items')->where('document_id', $documents['IRT'])->value('price'));
        $this->assertEquals(100, $this->row('accounts', $account)->opening_balance);
        $this->assertEquals(300, DB::table('transactions')->where('number', 't')->value('amount'));
        $this->assertEquals(500, DB::table('items')->where('name', 'i')->value('sale_price'));
        $this->assertSame('IRT', DB::table('settings')->where('company_id', $this->company->id)->where('key', 'default.currency')->value('value'));
        $this->assertEquals(['IRR' => 10, 'IRT' => 1], DB::table('currencies')->where('company_id', $this->company->id)->where('enabled', 1)->orderBy('code')->pluck('rate', 'code')->all());

        // A second run finds nothing left to do.
        $this->artisan('currency:to-toman', ['company' => $this->company->id, '--force' => true])->assertExitCode(0);
        $this->assertEquals(2000, $this->row('documents', $documents['IRR'])->amount);
        $this->assertEquals(500, DB::table('items')->where('name', 'i')->value('sale_price'));
    }

    public function testAOneToOneRialRateKeepsTheFiguresUnlessOverridden(): void
    {
        [$account, $documents] = $this->books('IRT', 1, 1);

        $dry = app(Toman::class)->convert($this->company->id, false, 10);
        $this->assertEquals(1, $dry['stored_rate']);
        $this->assertContains(['rial', '4,000 IRR', '400 IRT'], $dry['accounts']);

        app(Toman::class)->convert($this->company->id, true);
        $this->assertEquals(20000, $this->row('documents', $documents['IRR'])->amount);
        $this->assertEquals(1000, $this->row('accounts', $account)->opening_balance);
        $this->assertSame('IRT', $this->row('accounts', $account)->currency_code);
        $this->assertEquals(10, DB::table('currencies')->where('company_id', $this->company->id)->where('code', 'IRR')->value('rate'));
    }

    public function testSwitchingTheDefaultKeepsTenRialsToOneToman(): void
    {
        $this->books('IRR', 1, 1);
        $toman = \App\Models\Setting\Currency::where('code', 'IRT')->firstOrFail();

        $this->loginAs();
        $this->dispatch(new \App\Jobs\Setting\UpdateCurrency($toman, ['company_id' => $this->company->id, 'name' => 'تومان', 'code' => 'IRT', 'rate' => 1, 'default_currency' => 1]));

        $this->assertSame('IRT', setting('default.currency'));
        $this->assertEquals(10, DB::table('currencies')->where('company_id', $this->company->id)->where('code', 'IRR')->value('rate'));
    }

    public function testOtherCurrenciesAreRefused(): void
    {
        $this->artisan('currency:to-toman', ['company' => $this->company->id])->expectsOutputToContain('Nothing was changed')->assertExitCode(1);
    }

    public function testTomanIsTheDefaultAndDisplayFollowsTheCompanyRate(): void
    {
        $this->assertStringContainsString("'MONEY_DEFAULTS_CURRENCY', 'IRT'", file_get_contents(config_path('money.php')));
        config(['money.currencies.IRT.rate' => 1, 'money.currencies.IRR.rate' => 10]);
        $this->assertSame(0.1, DisplayScale::tomanPerRial());
        config(['money.currencies.IRR.rate' => 1]);
        $this->assertSame(1.0, DisplayScale::tomanPerRial());

        $view = new class() { use \App\Traits\Tailwind; };
        $this->assertSame(['#047b54', '#047b54', '#cc0000'], [$view->getDocumentColor('purple-500'), $view->getDocumentColor('#55588B'), $view->getDocumentColor('red-500')]);
    }
}
