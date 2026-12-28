<?php

namespace Tests\Support\E2E;

use App\Events\Document\DocumentMarkedSent;
use App\Jobs\Auth\CreateUser;
use App\Events\Document\PaymentReceived;
use App\Interfaces\Utility\TransactionNumber;
use App\Jobs\Banking\CreateTransaction;
use App\Jobs\Common\CreateCompany;
use App\Jobs\Common\CreateContact;
use App\Jobs\Common\CreateItem;
use App\Jobs\Document\CancelDocument;
use App\Jobs\Document\CreateDocument;
use App\Models\Auth\Role;
use App\Models\Common\Company;
use App\Models\Document\Document;
use App\Models\Setting\Category;
use App\Traits\Jobs;
use Illuminate\Support\Facades\URL;

/**
 * The fixed dataset every browser test starts from.
 *
 * Dates are stored Gregorian (the Jalali equivalent is noted beside each) and
 * amounts are whole Rials so totals can be asserted exactly.
 */
class Fixtures
{
    use Jobs;

    public const PASSWORD = 'E2e-Pass-1234';

    public function load(): array
    {
        $alpha = $this->company('شرکت آلفا', 'alpha@e2e.test');
        $alphaAdmin = $this->user('مدیر آلفا', 'admin@alpha.e2e.test', 'admin', $alpha);
        $alphaRestricted = $this->user('حسابدار فقط‌خواندنی', 'restricted@alpha.e2e.test', 'accountant', $alpha);
        $alphaCustomer = $this->customer($alpha, 'مشتری آلفا', 'customer@alpha.e2e.test', '09121234567');
        $alphaItem = $this->item($alpha, 'خدمات مشاوره', 1000000);
        $alphaCustomer2 = $this->customer($alpha, 'مشتری دوم آلفا', 'customer2@alpha.e2e.test', '09131234567');
        $alphaLongCustomer = $this->customer($alpha, 'شرکت بازرگانی و خدمات مهندسی پیشگامان صنعت ساختمان و تأسیسات شهری ایرانیان با مسئولیت محدود', 'customer-long@alpha.e2e.test', '09191234567');

        $invoices = [
            // 1405/06/10 .. 1405/07/08
            'alpha_draft' => $this->invoice($alpha, $alphaCustomer, $alphaItem, 'draft', '2026-09-01', '2026-09-30', 1500000),
            // 1405/06/01 .. 1405/06/31
            'alpha_sent' => $this->invoice($alpha, $alphaCustomer, $alphaItem, 'sent', '2026-08-23', '2026-09-22', 2000000),
            // 1405/05/01 .. 1405/05/31, 500,000 of 3,000,000 paid on 1405/05/10
            'alpha_partial' => $this->invoice($alpha, $alphaCustomer, $alphaItem, 'sent', '2026-07-23', '2026-08-22', 3000000, [500000, '2026-08-01']),
            // 1405/04/01, fully paid on 1405/04/05
            'alpha_paid' => $this->invoice($alpha, $alphaCustomer, $alphaItem, 'sent', '2026-06-22', '2026-07-22', 1200000, [1200000, '2026-06-26']),
            // 1405/03/01
            'alpha_cancelled' => $this->invoice($alpha, $alphaCustomer, $alphaItem, 'cancelled', '2026-05-22', '2026-06-21', 900000),
            // 1405/01/01 .. 1405/01/31 (overdue)
            'alpha_overdue' => $this->invoice($alpha, $alphaCustomer, $alphaItem, 'sent', '2026-03-21', '2026-04-20', 700000),
            // Extra payable invoices for online-payment scenarios (1405/06/15, 1405/06/16).
            'alpha_sent_b' => $this->invoice($alpha, $alphaCustomer, $alphaItem, 'sent', '2026-09-06', '2026-10-06', 800000),
            'alpha_sent_c' => $this->invoice($alpha, $alphaCustomer, $alphaItem, 'sent', '2026-09-07', '2026-10-07', 1100000),
            'alpha_sent_d' => $this->invoice($alpha, $alphaCustomer, $alphaItem, 'sent', '2026-09-08', '2026-10-08', 600000),
            // Card-to-card scenarios (1405/06/19 .. 1405/06/21).
            'alpha_bank_a' => $this->invoice($alpha, $alphaCustomer, $alphaItem, 'sent', '2026-09-10', '2026-10-10', 900000),
            'alpha_bank_b' => $this->invoice($alpha, $alphaCustomer, $alphaItem, 'sent', '2026-09-11', '2026-10-11', 400000),
            'alpha_bank_c' => $this->invoice($alpha, $alphaCustomer, $alphaItem, 'sent', '2026-09-12', '2026-10-12', 700000),
        ];

        // Long Persian text and many lines for the customer page layout (1405/06/21).
        $lines = [];
        for ($i = 1; $i <= 25; $i++) {
            $lines[] = ['name' => "ردیف {$i}: خدمات طراحی، نظارت عالیه و اجرای تأسیسات مکانیکی و الکتریکی ساختمان اداری مرکزی", 'price' => 100000 + $i * 1000, 'quantity' => ($i % 3) + 1];
        }
        $invoices['alpha_long'] = $this->invoice($alpha, $alphaLongCustomer, $alphaItem, 'sent', '2026-09-12', '2026-10-12', 0, null, 'IRR', 1, $lines);

        // A Toman invoice (250,000 IRT = 2,500,000 IRR at the fixed 1:10 unit ratio).
        $this->currency($alpha, 'IRT', 0.1);
        $invoices['alpha_irt'] = $this->invoice($alpha, $alphaCustomer, $alphaItem, 'sent', '2026-09-09', '2026-10-09', 250000, null, 'IRT', 0.1);

        // Dashboard date range (Phase 5): one income on each calendar boundary, in years no other
        // fixture uses. Amounts are 1,100,000 IRR times distinct powers of two, so a total names its rows.
        $dashboardIncome = [];
        foreach ([
            ['2025-03-19 12:00:00', 1100000],   // 1403/12/29
            ['2025-03-20 23:30:00', 2200000],   // 1403/12/30, last day of a leap Esfand
            ['2025-03-21 00:30:00', 4400000],   // 1404/01/01
            ['2025-04-20 18:00:00', 8800000],   // 1404/01/31, last day of Farvardin
            ['2025-04-21 09:00:00', 17600000],  // 1404/02/01
            ['2026-03-20 23:00:00', 35200000],  // 1404/12/29, last day of a common Esfand
        ] as [$paidAt, $amount]) {
            $this->income($alpha, $paidAt, $amount);
            $dashboardIncome[] = ['paid_at' => $paidAt, 'amount' => $amount];
        }

        $beta = $this->company('شرکت بتا', 'beta@e2e.test');
        $betaAdmin = $this->user('مدیر بتا', 'admin@beta.e2e.test', 'admin', $beta);
        $betaCustomer = $this->customer($beta, 'مشتری بتا', 'customer@beta.e2e.test', '09351234567');
        // A distinctive amount: it cannot coincide with alpha's totals or chart axis ticks.
        $betaItem = $this->item($beta, 'کالای بتا', 5432100);

        $invoices['beta_sent'] = $this->invoice($beta, $betaCustomer, $betaItem, 'sent', '2026-08-23', '2026-09-22', 5432100);

        return [
            'password' => self::PASSWORD,
            'companies' => [
                'alpha' => ['id' => $alpha->id, 'name' => 'شرکت آلفا'],
                'beta' => ['id' => $beta->id, 'name' => 'شرکت بتا'],
            ],
            'users' => [
                'alpha_admin' => ['id' => $alphaAdmin->id, 'email' => $alphaAdmin->email],
                'alpha_restricted' => ['id' => $alphaRestricted->id, 'email' => $alphaRestricted->email],
                'alpha_customer' => ['id' => $alphaCustomer->user_id, 'email' => $alphaCustomer->email, 'contact_id' => $alphaCustomer->id],
                'alpha_customer2' => ['id' => $alphaCustomer2->user_id, 'email' => $alphaCustomer2->email, 'contact_id' => $alphaCustomer2->id],
                'alpha_long_customer' => ['id' => $alphaLongCustomer->user_id, 'email' => $alphaLongCustomer->email, 'contact_id' => $alphaLongCustomer->id],
                'beta_admin' => ['id' => $betaAdmin->id, 'email' => $betaAdmin->email],
                'beta_customer' => ['id' => $betaCustomer->user_id, 'email' => $betaCustomer->email, 'contact_id' => $betaCustomer->id],
            ],
            'invoices' => array_map(fn (Document $invoice) => $this->describe($invoice), $invoices),
            'dashboard_income' => $dashboardIncome,
        ];
    }

    protected function company(string $name, string $email): Company
    {
        $company = $this->dispatch(new CreateCompany([
            'name' => $name,
            'email' => $email,
            'domain' => '',
            'currency' => 'IRR',
            'locale' => 'fa-IR',
            'country' => 'IR',
            'enabled' => '1',
            'settings' => [
                'wizard.completed' => '1',
                'email.protocol' => 'log',
                'localisation.calendar' => 'jalali',
                'localisation.persian_digits' => '1',
                'localisation.timezone' => 'Asia/Tehran',
                'localisation.financial_start' => '01-01',
                'localisation.date_format' => 'd M Y',
            ],
            'created_from' => 'core::e2e',
        ]));

        $company->makeCurrent(true);

        return $company;
    }

    protected function user(string $name, string $email, string $role, Company $company)
    {
        $company->makeCurrent(true);

        return $this->dispatch(new CreateUser([
            'name' => $name,
            'email' => $email,
            'password' => self::PASSWORD,
            'locale' => 'fa-IR',
            'companies' => [$company->id],
            'roles' => [Role::where('name', $role)->value('id')],
            'enabled' => '1',
        ]));
    }

    protected function customer(Company $company, string $name, string $email, string $phone)
    {
        $company->makeCurrent(true);

        return $this->dispatch(new CreateContact([
            'type' => 'customer',
            'name' => $name,
            'email' => $email,
            'phone' => $phone,
            'currency_code' => 'IRR',
            'password' => self::PASSWORD,
            'password_confirmation' => self::PASSWORD,
            'company_id' => $company->id,
            'enabled' => '1',
            'create_user' => 'true',
            'locale' => 'fa-IR',
        ]));
    }

    protected function item(Company $company, string $name, int $price)
    {
        $company->makeCurrent(true);

        return $this->dispatch(new CreateItem([
            'company_id' => $company->id,
            'type' => 'service',
            'name' => $name,
            'sale_price' => $price,
            'purchase_price' => 0,
            'enabled' => '1',
        ]));
    }

    protected function currency(Company $company, string $code, float $rate): void
    {
        $company->makeCurrent(true);

        if (\App\Models\Setting\Currency::where('code', $code)->exists()) {
            return;
        }

        $this->dispatch(new \App\Jobs\Setting\CreateCurrency([
            'company_id' => $company->id,
            'name' => currency($code)->getName(),
            'code' => $code,
            'rate' => $rate,
            'enabled' => 1,
            'symbol_first' => currency($code)->isSymbolFirst(),
            'decimal_mark' => currency($code)->getDecimalMark(),
            'thousands_separator' => currency($code)->getThousandsSeparator(),
        ]));
    }

    protected function invoice(Company $company, $customer, $item, string $status, string $issued, string $due, int $amount, ?array $payment = null, string $currency = 'IRR', float $rate = 1, ?array $lines = null): Document
    {
        $company->makeCurrent(true);

        $category_id = Category::income()->enabled()->value('id');

        $invoice = $this->dispatch(new CreateDocument([
            'company_id' => $company->id,
            'type' => Document::INVOICE_TYPE,
            'document_number' => app(\App\Interfaces\Utility\DocumentNumber::class)->getNextNumber(Document::INVOICE_TYPE, $customer),
            'status' => 'draft',
            'issued_at' => $issued . ' 10:00:00',
            'due_at' => $due . ' 10:00:00',
            'currency_code' => $currency,
            'currency_rate' => (string) $rate,
            'category_id' => $category_id,
            'contact_id' => $customer->id,
            'contact_name' => $customer->name,
            'contact_email' => $customer->email,
            'contact_phone' => $customer->phone,
            'contact_tax_number' => '',
            'contact_address' => '',
            'notes' => '',
            'amount' => 0,
            'items' => array_map(fn (array $line) => [
                'type' => Document::INVOICE_TYPE,
                'item_id' => $item->id,
                'name' => $line['name'],
                'description' => '',
                'quantity' => (string) $line['quantity'],
                'price' => $line['price'],
                'currency' => $currency,
                'tax_ids' => [],
            ], $lines ?? [['name' => $item->name, 'price' => $amount, 'quantity' => 1]]),
            'created_from' => 'core::e2e',
        ]));

        if (in_array($status, ['sent', 'cancelled'])) {
            event(new DocumentMarkedSent($invoice));
        }

        if ($payment) {
            // The same event a real payment raises; it assigns the transaction number
            event(new PaymentReceived($invoice->fresh(), [
                'type' => 'income',
                'amount' => $payment[0],
                'currency_code' => 'IRR',
                'currency_rate' => 1,
                'paid_at' => $payment[1] . ' 12:00:00',
                'account_id' => setting('default.account'),
                'payment_method' => 'offline-payments.cash.1',
                'created_from' => 'core::e2e',
            ]));
        }

        if ($status === 'cancelled') {
            $this->dispatch(new CancelDocument($invoice->fresh()));
        }

        return $invoice->fresh();
    }

    protected function income(Company $company, string $paidAt, int $amount): void
    {
        $company->makeCurrent(true);

        $this->dispatch(new CreateTransaction([
            'company_id' => $company->id,
            'type' => 'income',
            'number' => app(TransactionNumber::class)->getNextNumber('income', '', null),
            'account_id' => setting('default.account'),
            'paid_at' => $paidAt,
            'amount' => $amount,
            'currency_code' => 'IRR',
            'currency_rate' => 1,
            'category_id' => Category::income()->enabled()->value('id'),
            'payment_method' => 'offline-payments.cash.1',
            'description' => 'e2e dashboard date range',
            'created_from' => 'core::e2e',
        ]));
    }

    protected function describe(Document $invoice): array
    {
        $invoice->company->makeCurrent(true);
        app('url')->defaults(['company_id' => $invoice->company_id]);

        return [
            'id' => $invoice->id,
            'company_id' => $invoice->company_id,
            'number' => $invoice->document_number,
            'status' => $invoice->status,
            'amount' => (float) $invoice->amount,
            'currency_code' => $invoice->currency_code,
            'paid' => (float) $invoice->paid,
            'issued_at' => $invoice->issued_at->toDateString(),
            'due_at' => $invoice->due_at->toDateString(),
            'signed_url' => URL::signedRoute('signed.invoices.show', [$invoice->id]),
            'portal_url' => route('portal.invoices.show', $invoice->id),
            'admin_url' => route('invoices.show', $invoice->id),
            'signed_pdf_url' => URL::signedRoute('signed.invoices.pdf', [$invoice->id]),
            'signed_print_url' => URL::signedRoute('signed.invoices.print', [$invoice->id]),
        ];
    }
}
