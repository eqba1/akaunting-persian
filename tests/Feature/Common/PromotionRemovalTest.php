<?php

namespace Tests\Feature\Common;

use App\Events\Document\DocumentMarkedSent;
use App\Jobs\Common\CreateDashboard;
use App\Jobs\Document\CreateDocument;
use App\Models\Common\Contact;
use App\Models\Common\Dashboard;
use App\Models\Common\Item;
use App\Models\Common\Widget;
use App\Models\Document\Document;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Tests\Feature\FeatureTestCase;

/**
 * The admin, portal, signed, preview and auth layouts name Akaunting, as its license requires, and carry
 * no promotion of its products or sign-ups.
 */
class PromotionRemovalTest extends FeatureTestCase
{
    protected function assertNamedWithoutPromotion(TestResponse $response, string $page): void
    {
        $response->assertOk();

        $html = $response->getContent();

        $needles = [
            trans('portal.create_your_invoice'),
            trans('portal.get_started'),
            'utm_campaign=plg',
            'assets.akaunting.com',
            // The help icon in the admin and portal menus pointed at Akaunting's own support site.
            'akaunting.com/support',
        ];

        $this->assertStringContainsString(trans('footer.powered'), $html, "{$page} does not name Akaunting");
        $this->assertStringContainsString('href="' . trans('footer.link') . '"', $html, $page);

        foreach ($needles as $needle) {
            $this->assertStringNotContainsString($needle, $html, "{$page} contains \"{$needle}\"");
        }
    }

    protected function customer(): Contact
    {
        return Contact::where('email', 'customer@company.com')->firstOrFail();
    }

    protected function customerUser()
    {
        return user_model_class()::where('email', 'customer@company.com')->firstOrFail();
    }

    protected function invoice(): Document
    {
        $contact = $this->customer();
        $item = Item::factory()->enabled()->create();

        $invoice = $this->dispatch(new CreateDocument(Document::factory()->invoice()->raw([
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
        ])));

        event(new DocumentMarkedSent($invoice));

        return $invoice->fresh();
    }

    public function testSignInPageNamesAkaunting(): void
    {
        $this->assertNamedWithoutPromotion($this->get(route('login')), 'sign-in');
    }

    public function testAdminDashboardNamesAkauntingAndTheVersion(): void
    {
        $response = $this->loginAs()->get(route('dashboard'));

        $this->assertNamedWithoutPromotion($response, 'admin dashboard');
        $response->assertSee('data-testid="sidebar-version"', false);
        $response->assertSee(trans('footer.version'));
    }

    public function testNewDashboardsDoNotGetTheBankFeedsAdvert(): void
    {
        $dashboard = $this->dispatch(new CreateDashboard([
            'company_id' => company_id(),
            'name' => 'Fresh dashboard',
            'default_widgets' => 'core',
            'users' => $this->user->id,
        ]));

        $classes = Widget::where('dashboard_id', $dashboard->id)->pluck('class')->all();

        $this->assertNotEmpty($classes);
        $this->assertNotContains('App\Widgets\BankFeeds', $classes);
    }

    public function testAnExistingBankFeedsWidgetShowsNoAdvertWithoutTheApp(): void
    {
        $dashboard = Dashboard::where('company_id', company_id())->firstOrFail();

        Widget::create([
            'company_id' => company_id(),
            'dashboard_id' => $dashboard->id,
            'class' => 'App\Widgets\BankFeeds',
            'name' => trans('widgets.bank_feeds'),
            'sort' => 99,
            'settings' => ['width' => 'w-full lg:w-1/2 lg:px-12 my-8'],
        ]);

        $response = $this->loginAs()->get(route('dashboards.show', $dashboard->id));

        $this->assertNamedWithoutPromotion($response, 'dashboard with a Bank Feeds widget');
        $response->assertDontSee(trans('widgets.description.bank_feeds'), false);
    }

    public function testEmptyPortalListsAreNeutral(): void
    {
        $user = $this->customerUser();

        $invoices = $this->loginAs($user)->get(route('portal.invoices.index'));
        $this->assertNamedWithoutPromotion($invoices, 'portal invoices');
        $invoices->assertSee(trans('portal.no_invoices'));

        $payments = $this->loginAs($user)->get(route('portal.payments.index'));
        $this->assertNamedWithoutPromotion($payments, 'portal payments');
        $payments->assertSee(trans('portal.no_payments'));
    }

    public function testCustomerInvoicePagesNameAkaunting(): void
    {
        $invoice = $this->invoice();

        $this->assertNamedWithoutPromotion($this->loginAs($this->customerUser())->get(route('portal.invoices.show', $invoice->id)), 'portal invoice');

        $finish = $this->loginAs($this->customerUser())->get(route('portal.invoices.finish', $invoice->id));
        $this->assertNamedWithoutPromotion($finish, 'portal finish');
        $finish->assertSee(trans('portal.payment_received'));

        auth()->logout();
        app('url')->defaults(['company_id' => $invoice->company_id]);

        $this->assertNamedWithoutPromotion($this->get(URL::signedRoute('signed.invoices.show', [$invoice->id])), 'signed invoice');

        $signedFinish = $this->get(URL::signedRoute('signed.invoices.finish', [$invoice->id]));
        $this->assertNamedWithoutPromotion($signedFinish, 'signed finish');
        $signedFinish->assertSee(trans('portal.payment_received'));

        $this->assertNamedWithoutPromotion($this->loginAs()->get(route('preview.invoices.show', $invoice->id)), 'preview invoice');
    }
}
