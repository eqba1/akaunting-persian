<?php

namespace Modules\SmsNotifications\Tests\Feature;

use App\Models\Common\Contact;
use App\Models\Common\Item;
use App\Models\Document\Document;
use App\Models\Document\DocumentHistory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Modules\SmsNotifications\Models\Message;
use Modules\SmsNotifications\Services\DueCalendar;
use Tests\Feature\FeatureTestCase;

final class PhoneDueTest extends FeatureTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Http::preventStrayRequests();
        Notification::fake();
        $this->travelTo(now('Asia/Tehran')->setDate(2026, 12, 31)->setTime(9, 0));
    }

    private function fields(array $more = []): array
    {
        // 15 Dey 1405 is 2027-01-05.
        return $more + ['name' => 'فروشگاه رضایی', 'amount' => '۱٬۵۰۰٬۰۰۰', 'note' => 'قسط دوم',
            'date' => 15, 'month' => 10, 'year' => 1405, 'token' => (string) Str::uuid()];
    }

    private function add(array $more = [])
    {
        return $this->postJson(route('sms-notifications.compact.due.add'), $this->fields($more));
    }

    public function testAddsOneOpenBillThatTheCalendarShows(): void
    {
        $this->loginAs();
        $fields = $this->fields();
        $this->add($fields)->assertOk()->assertJsonPath('url', route('sms-notifications.compact', ['tab' => 'dates', 'day' => '2027-01-05']));
        $this->add($fields)->assertOk();

        $bill = Document::bill()->sole();
        $this->assertSame('received', $bill->status);
        $this->assertSame('2026-12-31', $bill->issued_at->toDateString());
        $entry = app(DueCalendar::class)->range('2027-01-05', '2027-01-06', true, false)->sole();
        $this->assertSame('فروشگاه رضایی', $entry['name']);
        $this->assertEquals(default_currency() === 'IRR' ? 15000000 : 1500000, $entry['raw']);

        // The same vendor and the same item are used again.
        $this->add(['note' => null, 'date' => 1])->assertOk();
        $this->assertSame(1, Contact::vendor()->where('name', 'فروشگاه رضایی')->count());
        $this->assertSame(1, Item::where('name', 'بدهی سررسیددار')->count());
        $this->assertSame('2026-12-22', Document::bill()->latest('id')->first()->issued_at->toDateString());
        $this->assertSame(0, Message::count());
        Notification::assertNothingSent();
        Http::assertNothingSent();
    }

    public function testRialCompanyTypesTomans(): void
    {
        $this->loginAs();
        setting()->set('default.currency', 'IRR');
        setting()->save();
        $this->add(['amount' => '1,000'])->assertOk();
        $this->assertSame('۱٬۰۰۰ تومان', app(DueCalendar::class)->range('2027-01-05', '2027-01-06', true, false)->sole()['amount']);
    }

    public function testRefusesBadInput(): void
    {
        $this->withExceptionHandling();
        $this->loginAs();
        $this->add(['name' => ''])->assertJsonValidationErrors('name');
        foreach (['', 'abc', '0', '-5'] as $amount) {
            $this->add(['amount' => $amount])->assertJsonValidationErrors('amount');
        }
        // Mehr has 30 days, Esfand 1405 has 29.
        $this->add(['date' => 31, 'month' => 7])->assertJsonValidationErrors('day');
        $this->add(['date' => 30, 'month' => 12])->assertJsonValidationErrors('day');
        $this->assertSame(0, Document::bill()->count());
    }

    public function testMovesOnlyTheDueDateOfAnOpenDocument(): void
    {
        $this->withExceptionHandling();
        $this->loginAs();
        foreach (['bill' => 'received', 'invoice' => 'sent'] as $type => $status) {
            $document = Document::factory()->{$type}()->create(['type' => $type, 'amount' => 3000, 'status' => $status,
                'issued_at' => '2026-12-20 00:00:00', 'due_at' => '2027-01-01 00:00:00'])->fresh();
            $before = $document->getAttributes();
            $url = route('sms-notifications.compact.due.move', $document->id);
            $this->get(route('sms-notifications.compact', ['tab' => 'dates', 'day' => '2027-01-01']))->assertOk()->assertSee($url);

            $this->patchJson($url, ['date' => 15, 'month' => 10, 'year' => 1405])->assertOk();
            $after = $document->fresh()->getAttributes();
            $this->assertSame('2027-01-05 00:00:00', $after['due_at']);
            unset($before['due_at'], $after['due_at'], $before['updated_at'], $after['updated_at']);
            $this->assertSame($before, $after);
            $this->assertTrue(DocumentHistory::where('document_id', $document->id)->where('description', 'like', 'تغییر سررسید%')->exists());

            $this->patchJson($url, ['date' => 1, 'month' => 9, 'year' => 1405])->assertJsonValidationErrors('day');

            $document->fresh()->update(['status' => 'paid']);
            $this->patchJson($url, ['date' => 16, 'month' => 10, 'year' => 1405])->assertNotFound();
        }
    }

    public function testNeedsPermission(): void
    {
        $bill = Document::factory()->bill()->create(['amount' => 3000, 'status' => 'received', 'due_at' => '2027-01-01']);
        $role = role_model_class()::create(['name' => 'looker', 'display_name' => 'Looker']);
        $role->permissions()->sync(\App\Models\Auth\Permission::whereIn('name', ['read-admin-panel', 'read-purchases-bills'])->pluck('id')->all());
        $user = $this->dispatch(new \App\Jobs\Auth\CreateUser(array_merge(user_model_class()::factory()->enabled()->raw(), [
            'roles' => (string) $role->id, 'companies' => [company_id()],
        ])));
        DB::table('users')->where('id', $user->id)->update(['enabled' => 1]);
        $this->withExceptionHandling();
        $this->loginAs($user->fresh());

        $this->get(route('sms-notifications.compact', ['tab' => 'dates', 'day' => '2027-01-01']))->assertOk()
            ->assertSee($bill->contact_name)->assertDontSee('<form', false);
        $this->add()->assertForbidden();
        $this->patchJson(route('sms-notifications.compact.due.move', $bill->id), ['date' => 15, 'month' => 10, 'year' => 1405])->assertForbidden();
        $this->assertSame(1, Document::bill()->count());
    }
}
