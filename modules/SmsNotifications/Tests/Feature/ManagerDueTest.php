<?php

namespace Modules\SmsNotifications\Tests\Feature;

use App\Models\Document\Document;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Modules\Cheques\Models\Cheque;
use Modules\SmsNotifications\Jobs\SendMessage;
use Modules\SmsNotifications\Models\Message;
use Modules\SmsNotifications\Services\DueCalendar;
use Modules\SmsNotifications\Services\Outbox;
use Modules\SmsNotifications\Support\SmsSettings;
use Tests\Feature\FeatureTestCase;

final class ManagerDueTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Http::fake(['api.kavenegar.com/*' => Http::response([
            'return' => ['status' => 200], 'entries' => [['messageid' => 4321, 'status' => 1, 'cost' => 1]],
        ])]);
        Queue::fake();
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 31)->setTime(9, 0));
        setting()->set([
            'sms-notifications.enabled' => '1',
            'sms-notifications.provider' => 'kavenegar',
            'sms-notifications.mode' => 'live',
            SmsSettings::apiKeySetting('kavenegar') => SmsSettings::encrypt('key-for-tests-only'),
            'sms-notifications.manager_due_enabled' => '1',
            'sms-notifications.manager_due_phone' => '۰۹۱۲۱۲۳۴۵۶۷',
        ]);
        setting()->save();
    }

    private function persian(): void
    {
        $this->loginAs();
        user()->update(['locale' => 'fa-IR']);
        app()->setLocale('fa-IR');
    }

    private function bill(string $status = 'received', int $days = 1): Document
    {
        return Document::factory()->bill()->create([
            'amount' => 13600, 'status' => $status,
            'due_at' => now('Asia/Tehran')->addDays($days)->toDateString(),
        ]);
    }

    private function runDue(bool $dry = false): void
    {
        $this->artisan('sms-notifications:manager-due', $dry ? ['--dry-run' => true] : [])->assertExitCode(0);
        $this->company->makeCurrent(true);
    }

    public function testOpenBillsAndIssuedChequesOnlyOnceAndOnlyForManager(): void
    {
        $bill = $this->bill();
        foreach (['paid', 'cancelled', 'draft'] as $status) {
            $this->bill($status);
        }
        $this->bill('received', 2);
        $this->bill('received', 0);
        foreach (['outstanding', 'cleared', 'refunded', 'in_hand'] as $i => $status) {
            Cheque::create(['company_id' => company_id(), 'contact_id' => $bill->contact_id, 'number' => (string) (123 + $i),
                'direction' => $i === 3 ? 'received' : 'issued', 'status' => $status, 'due_at' => '2027-01-01',
                'currency_code' => 'IRR', 'amount' => 125000]);
        }

        $this->runDue(true);
        $this->assertSame(0, Message::count());
        $this->runDue();
        $this->assertSame(2, Message::count());
        Queue::assertPushed(SendMessage::class, 2);
        $messages = Message::all();
        foreach ($messages as $msg) {
            $this->assertSame('09121234567', $msg->receptor);
            $this->assertNull($msg->contact_id);
            $job = new SendMessage(company_id(), $msg->id);
            $job->handle(app(Outbox::class));
            $job->handle(app(Outbox::class));
            $this->assertSame(Message::SENT, $msg->fresh()->status);
        }
        $this->runDue();
        $this->assertSame(2, Message::count());
        Http::assertSentCount(2);
        $this->assertStringContainsString('۱۲٬۵۰۰ تومان', Message::where('dedupe_key', 'like', 'manager_due:cheque:%')->first()->message);
    }

    public function testRevalidatesAfterSettlementAndDateChange(): void
    {
        $a = $this->bill();
        $b = $this->bill();
        $this->runDue();
        $a->update(['status' => 'paid']);
        $b->update(['due_at' => '2027-01-05']);
        foreach (Message::all() as $msg) {
            app(Outbox::class)->send($msg);
        }
        $this->assertSame(2, Message::where('status', Message::SKIPPED)->count());
        Http::assertNothingSent();
    }

    public function testOptOutDisabledModuleAndExpiredQueue(): void
    {
        $this->bill();
        setting()->set('sms-notifications.manager_due_enabled', '0');
        setting()->save();
        $this->runDue();
        $this->assertSame(0, Message::count());
        setting()->set('sms-notifications.manager_due_enabled', '1');
        setting()->save();
        $this->runDue();
        $this->travel(1)->day();
        app(Outbox::class)->send(Message::firstOrFail());
        $this->assertSame(Message::SKIPPED, Message::first()->status);
        DB::table('modules')->where('alias', 'sms-notifications')->update(['enabled' => 0]);
        $this->assertNull(app(DueCalendar::class)->recipient());
        Http::assertNothingSent();
    }

    public function testCalendarAndReadOnlyMobileViews(): void
    {
        $this->persian();
        $bill = $this->bill();
        $this->get(route('sms-notifications.calendar', ['day' => '2027-01-01']))
            ->assertOk()->assertSee('یادآور پیامکی')->assertSee(route('bills.show', $bill->id))->assertSee('as-mobile')
            ->assertSee('ashkra.css')->assertSee('بدهی‌های باز ماه')->assertSee('data-count="1"', false);
        foreach (['home', 'dates', 'activity', 'wallet', 'summary'] as $tab) {
            $response = $this->get(route('sms-notifications.compact', ['tab' => $tab, 'day' => '2027-01-01']))
                ->assertOk()->assertHeader('X-Ashkra-Compact', '1')
                ->assertDontSee('manager-rule')->assertDontSee('settings')
                ->assertDontSee('/create')->assertDontSee('/edit')->assertDontSee(route('bills.show', $bill->id))->assertSee('تقویم');
            // Due dates are the only thing a phone can change.
            $this->assertSame($tab === 'dates' ? 2 : 0, substr_count($response->getContent(), '<form'));
            if ($tab === 'home') {
                $response->assertSee('بدهی')->assertSee('مشاهدهٔ تقویم');
            }
            if ($tab === 'dates') {
                $response->assertSee('صورت‌حساب خرید');
            }
        }
        Http::assertNothingSent();
    }

    public function testOtherLanguagesKeepTheOriginalInterface(): void
    {
        $this->loginAs();
        $this->get(route('dashboard'))->assertOk()->assertDontSee('id="as-mobile"', false)->assertDontSee('ashkra-ui')->assertDontSee('خوش برگشتی');
    }

    public function testCalendarFiltersSeparateOpenReceivableAndSettledDocuments(): void
    {
        $this->persian();
        $open = $this->bill();
        $paid = $this->bill('paid');
        $sale = Document::factory()->invoice()->create(['type' => Document::INVOICE_TYPE, 'amount' => 3000, 'status' => 'sent', 'due_at' => '2027-01-01']);
        foreach (['all' => [1, 0, 1], 'pay' => [1, 0, 0], 'get' => [0, 0, 1], 'cleared' => [0, 1, 0]] as $scope => $expected) {
            $html = $this->get(route('sms-notifications.calendar', ['day' => '2027-01-01', 'scope' => $scope]))->assertOk()->getContent();
            foreach ([route('bills.show', $open->id), route('bills.show', $paid->id), route('invoices.show', $sale->id)] as $i => $url) {
                $this->assertSame((bool) $expected[$i], str_contains($html, 'href="' . $url . '"'), "$scope $i");
            }
        }
    }

    public function testPhoneSearchFindsTransactionsAndDocumentsInEitherDigitScript(): void
    {
        $this->persian();
        $bill = $this->bill();
        $bill->update(['document_number' => 'BILL-90817']);
        \App\Models\Banking\Transaction::factory()->income()->create(['description' => 'فروش ویژه', 'currency_code' => default_currency(), 'currency_rate' => 1]);
        $this->get(route('sms-notifications.compact', ['tab' => 'activity', 'q' => '۹۰۸۱۷']))->assertOk()->assertSee('BILL-۹۰۸۱۷')->assertDontSee('فروش ویژه');
        $this->get(route('sms-notifications.compact', ['tab' => 'activity', 'q' => 'ویژه']))->assertOk()->assertSee('فروش ویژه');
        $this->get(route('sms-notifications.compact', ['tab' => 'activity', 'q' => '%']))->assertOk()->assertSee('تراکنشی پیدا نشد');
        $this->get(route('sms-notifications.compact', ['tab' => 'activity', 'q' => 'ویژه', 'kind' => 'expense']))->assertOk()->assertSee('تراکنشی پیدا نشد');
    }

    public function testReminderIsScheduledDailyAtNineInTehranAndLabelledInTheLog(): void
    {
        $event = collect(app(\Illuminate\Console\Scheduling\Schedule::class)->events())
            ->first(fn ($event) => str_contains((string) $event->command, 'sms-notifications:manager-due'));
        $this->assertSame('0 9 * * *', $event->expression);
        $this->assertSame('Asia/Tehran', (string) $event->timezone);
        foreach (['fa-IR', 'en-GB', 'en-US'] as $locale) {
            $this->assertTrue(\Illuminate\Support\Facades\Lang::hasForLocale('sms-notifications::general.events.manager_due', $locale));
        }
    }

    public function testManagerCanUseTheRuleWithoutTheChequesModule(): void
    {
        $this->loginAs();
        DB::table('modules')->where('alias', 'cheques')->update(['enabled' => 0]);
        DB::table('role_permissions')->whereIn('permission_id', DB::table('permissions')->where('name', 'like', '%-cheques-cheques')->pluck('id'))->delete();
        \Illuminate\Support\Facades\Cache::flush();
        $this->get(route('sms-notifications.calendar.rule.edit'))->assertOk()->assertSee('manager-rule')->assertSee('ماژول چک برای این شرکت فعال نیست');
    }

    public function testRuleValidationAndSaving(): void
    {
        $this->loginAs();
        $url = route('sms-notifications.calendar.rule');
        $this->post($url, ['phone' => '123', 'enabled' => 1, 'bills' => 1])->assertSessionHasErrors('phone');
        $this->post($url, ['enabled' => 1])->assertSessionHasErrors('rule');
        $this->post($url, ['enabled' => 1, 'cheques' => 1])->assertRedirect(route('sms-notifications.calendar.rule.edit'));
        $this->assertFalse((bool) setting('sms-notifications.manager_due_bills'));
        $this->assertSame('09121234567', app(DueCalendar::class)->recipient());
        $this->post($url)->assertRedirect();
        $this->assertNull(app(DueCalendar::class)->recipient());
        Http::assertNothingSent();
    }

    public function testAccountantCannotEditManagerDetailsOrInventTabs(): void
    {
        $user = $this->dispatch(new \App\Jobs\Auth\CreateUser(array_merge(user_model_class()::factory()->enabled()->raw(), [
            'roles' => (string) role_model_class()::where('name', 'accountant')->value('id'),
            'companies' => [company_id()],
        ])));
        DB::table('users')->where('id', $user->id)->update(['enabled' => 1]);
        $this->withExceptionHandling();
        $this->loginAs($user->fresh());
        $this->get(route('sms-notifications.calendar'))->assertOk()->assertDontSee('یادآور پیامکی');
        $this->get(route('sms-notifications.calendar.rule.edit'))->assertForbidden();
        $this->post(route('sms-notifications.calendar.rule'), ['enabled' => 0])->assertForbidden();
        $this->get(route('sms-notifications.compact', ['tab' => 'settings']))->assertNotFound();
        $this->get(route('sms-notifications.compact', ['tab' => 'dates', 'day' => '2027-02-31']))->assertStatus(422);
        Http::assertNothingSent();
    }

    public function testPersianDashboardAndRialConversion(): void
    {
        $this->loginAs();
        user()->update(['locale' => 'fa-IR']);
        app()->setLocale('fa-IR');
        $rial = money(10305, 'IRR');
        $this->assertSame('۱,۰۳۰.۵ تومان', \App\Utilities\DisplayScale::format($rial));
        $this->assertSame('IRR', $rial->getCurrency()->getCurrency());
        $this->get(route('dashboard'))->assertOk()->assertSee('as-mobile')
            ->assertSee('تقویم سررسیدها')->assertSee('ashkra.css')->assertSee('خوش برگشتی')->assertSee('تراکنش‌های اخیر')->assertSee('مطالبات و بدهی‌ها');
    }

    public function testPartialPaymentsAndRecheckingTheRecipient(): void
    {
        $bill = $this->bill();
        $bill->refresh()->update(['amount' => 13600, 'status' => 'partial', 'currency_code' => 'IRR']);
        \App\Models\Banking\Transaction::factory()->create([
            'document_id' => $bill->id, 'type' => 'expense',
            'currency_code' => 'IRR', 'currency_rate' => 1, 'amount' => 2600,
        ]);
        $this->assertSame('۱٬۱۰۰ تومان', app(DueCalendar::class)->tomorrow()->sole()['amount']);
        $this->runDue();
        $message = Message::where('event', Message::EVENT_MANAGER_DUE)->sole();
        setting()->set('sms-notifications.manager_due_phone', '09121234568');
        setting()->save();
        app(Outbox::class)->send($message);
        $this->assertSame(Message::SKIPPED, $message->fresh()->status);
        Http::assertNothingSent();
    }

    public function testSalesAppearInCalendarButNeverGenerateManagerDebtSms(): void
    {
        Document::factory()->invoice()->create(['type' => Document::INVOICE_TYPE, 'amount' => 3000, 'status' => 'sent',
            'due_at' => '2027-01-01']);
        $this->assertSame('invoice', app(DueCalendar::class)->range('2027-01-01', '2027-01-02', false, false, true)->sole()['kind']);
        $this->runDue();
        $this->assertSame(0, Message::where('event', Message::EVENT_MANAGER_DUE)->count());
        $this->loginAs();
        $this->get(route('sms-notifications.compact', ['tab' => 'dates', 'day' => '2027-01-01']))
            ->assertOk()->assertSee('فاکتور فروش');
        Http::assertNothingSent();
    }

    public function testMonthlySummaryUsesActualTransactions(): void
    {
        $this->loginAs();
        foreach (['expense'=>2600, 'income'=>8900] as $type=>$value) {
            \App\Models\Banking\Transaction::factory()->create([
                'type'=>$type, 'paid_at'=>'2026-12-31 08:30:00', 'amount'=>$value,
                'currency_code'=>default_currency(), 'currency_rate'=>1,
            ]);
        }
        $this->get(route('sms-notifications.compact', ['tab'=>'summary']))
            ->assertOk()->assertSee('جزئیات هزینه‌ها')->assertSee(DueCalendar::amount(6300, default_currency()))
            ->assertSee('conic-gradient')->assertDontSee('<form', false);
        Http::assertNothingSent();
    }

    public function testCurrencyFormatting(): void
    {
        $this->assertSame('۱٬۰۰۰ تومان', DueCalendar::amount(10000, 'IRR'));
        $this->assertSame('۱۰٬۰۰۰ تومان', DueCalendar::amount(10000, 'IRT'));
        $this->assertSame('۱۰٫۵ تومان', DueCalendar::amount(105, 'IRR'));
    }
}
