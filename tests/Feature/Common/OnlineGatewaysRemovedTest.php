<?php

namespace Tests\Feature\Common;

use App\Jobs\Common\CreateCompany;
use App\Models\Banking\Transaction;
use App\Utilities\InvoicePaymentOptions;
use App\Utilities\Modules;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Tests\Feature\FeatureTestCase;

class OnlineGatewaysRemovedTest extends FeatureTestCase
{
    protected const RETIRED = ['paypal-standard', 'iranian-payments.zarinpal'];

    public function testNoGatewayModuleOrRouteIsLeft(): void
    {
        $this->assertNull(module('iranian-payments'));
        $this->assertNull(module('paypal-standard'));

        foreach (Route::getRoutes() as $route) {
            $this->assertDoesNotMatchRegularExpression('/iranian-payments|zarinpal|paypal/', $route->uri());
        }

        $this->assertNotContains('online', InvoicePaymentOptions::ALL);
    }

    public function testNewCompaniesGetNoGateway(): void
    {
        $company = $this->dispatch(new CreateCompany([
            'name' => 'Fresh', 'email' => 'fresh@example.test', 'currency' => 'IRR', 'locale' => 'fa-IR', 'enabled' => '1',
        ]));

        $aliases = DB::table('modules')->where('company_id', $company->id)->pluck('alias')->all();

        $this->assertContains('offline-payments', $aliases);
        $this->assertContains('bank-transfer', $aliases);
        $this->assertNotContains('iranian-payments', $aliases);
        $this->assertNotContains('paypal-standard', $aliases);
    }

    public function testOldGatewayTransactionsKeepTheirLabelButNobodyCanChooseIt(): void
    {
        $this->loginAs();
        Modules::clearPaymentMethodsCache();

        $transaction = Transaction::factory()->income()->create();

        foreach (self::RETIRED as $code) {
            $label = trans(Modules::RETIRED_PAYMENT_METHODS[$code]);

            $this->assertStringNotContainsString('invoice_payments.', $label);
            $this->assertArrayNotHasKey($code, Modules::getPaymentMethods());
            $this->assertArrayNotHasKey($code, Modules::getPaymentMethods('admin'));

            DB::table('transactions')->where('id', $transaction->id)->update(['payment_method' => $code]);

            $this->assertSame($label, Transaction::find($transaction->id)->payment_method_title);
            $this->assertTrue(validator(['m' => $code], ['m' => 'payment_method'])->passes());
        }
    }

    public function testMigrationSwitchesTheModuleRowsOffAndKeepsThem(): void
    {
        $id = DB::table('modules')->insertGetId([
            'company_id' => company_id(), 'alias' => 'iranian-payments', 'enabled' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $migration = require database_path('migrations/2026_12_28_000000_retire_iranian_payments.php');
        $migration->up();
        $migration->up();

        $this->assertEquals(0, DB::table('modules')->where('id', $id)->value('enabled'));
    }
}
