<?php

namespace Tests\Feature\Sales;

use App\Jobs\Sale\CreatePostalLabels;
use App\Models\Common\Contact;
use App\Models\Document\Document;
use App\Models\Sale\PostalLabel;
use App\Utilities\PostalLabels;
use Tests\Feature\FeatureTestCase;

class PostalLabelsTest extends FeatureTestCase
{
    protected function enable(bool $enabled = true): void
    {
        setting()->set('postal_label.enabled', $enabled ? '1' : '0');
        setting()->save();
    }

    protected function customers(int $count = 3)
    {
        return Contact::factory()->customer()->enabled()->count($count)->create([
            'address' => 'بلوار خارزمی، کوچه نرگس',
            'city' => 'تهران',
            'zip_code' => '1234567890',
            'phone' => '09120000000',
        ]);
    }

    public function testItIsDisabledByDefaultAndHiddenFromTheMenu(): void
    {
        $this->assertFalse(PostalLabels::enabled());

        $this->loginAs()
            ->get(route('invoices.index'))
            ->assertOk()
            ->assertDontSee(route('postal-labels.index'), false);

        $this->loginAs()
            ->get(route('postal-labels.index'))
            ->assertRedirect(route('dashboard'));
    }

    public function testOnlineShopsHaveItOnUntilTurnedOff(): void
    {
        setting()->set('company.business_type', PostalLabels::ONLINE_SHOP);
        setting()->save();

        $this->assertTrue(PostalLabels::enabled());

        $this->enable(false);

        $this->assertFalse(PostalLabels::enabled());
    }

    public function testTheSettingsPageTurnsItOnAndTheMenuShowsIt(): void
    {
        $this->loginAs()
            ->get(route('settings.postal-label.edit'))
            ->assertOk()
            ->assertSee(trans('postal_labels.templates.bordered'));

        $this->loginAs()
            ->patch(route('settings.postal-label.update'), [
                '_prefix' => 'postal_label',
                'enabled' => '1',
                'template' => 'grid',
                'sender_name' => 'فروشگاه تست',
            ])
            ->assertOk();

        $this->assertTrue(PostalLabels::enabled());
        $this->assertSame('grid', PostalLabels::defaultTemplate());
        $this->assertSame('فروشگاه تست', PostalLabels::sender()['sender_name']);

        $this->loginAs()
            ->get(route('invoices.index'))
            ->assertOk()
            ->assertSee(route('postal-labels.index'), false);
    }

    public function testItCreatesOneLabelPerSelectedCustomer(): void
    {
        $this->enable();

        $customers = $this->customers();

        $this->loginAs()->get(route('postal-labels.create'))->assertOk();

        $this->loginAs()
            ->post(route('postal-labels.store'), [
                'contact_ids' => $customers->pluck('id')->all(),
                'template' => 'express',
            ])
            ->assertOk()
            ->assertJson(['success' => true]);

        $this->assertSame(3, PostalLabel::count());

        foreach ($customers as $customer) {
            $this->assertDatabaseHas('postal_labels', [
                'company_id' => $this->company->id,
                'contact_id' => $customer->id,
                'receiver_name' => $customer->name,
                'receiver_city' => 'تهران',
                'template' => 'express',
                'sender_name' => setting('company.name'),
            ]);
        }

        $this->loginAs()
            ->get(route('postal-labels.index'))
            ->assertOk()
            ->assertSee($customers->first()->name);
    }

    public function testAReceiverIsRequired(): void
    {
        $this->enable();

        $this->withExceptionHandling()
            ->loginAs()
            ->postJson(route('postal-labels.store'), [])
            ->assertStatus(422)
            ->assertJsonValidationErrors('contact_ids');
    }

    public function testItUpdatesAndDeletesALabel(): void
    {
        $this->enable();

        $label = $this->dispatch(new CreatePostalLabels(['receiver_name' => 'گیرنده دستی']))->first();

        $this->loginAs()->get(route('postal-labels.edit', $label->id))->assertOk();

        $this->loginAs()
            ->patch(route('postal-labels.update', $label->id), ['receiver_name' => 'نام جدید', 'receiver_city' => 'مشهد'])
            ->assertOk();

        $this->assertDatabaseHas('postal_labels', ['id' => $label->id, 'receiver_name' => 'نام جدید', 'receiver_city' => 'مشهد']);

        $this->loginAs()->delete(route('postal-labels.destroy', $label->id))->assertOk();

        $this->assertSoftDeleted('postal_labels', ['id' => $label->id]);
    }

    public function testEveryTemplatePrintsTheLabels(): void
    {
        $this->enable();

        $labels = $this->dispatch(new CreatePostalLabels(['contact_ids' => $this->customers(5)->pluck('id')->all()]));
        $ids = $labels->pluck('id')->implode(',');

        foreach (array_keys(PostalLabels::TEMPLATES) as $template) {
            $this->loginAs()
                ->get(route('postal-labels.print-selected', ['ids' => $ids, 'template' => $template]))
                ->assertOk()
                ->assertSee('template-' . $template, false)
                ->assertSee(e($labels->last()->receiver_name), false);
        }
    }

    public function testItDownloadsAPdfWithPersianText(): void
    {
        $this->enable();

        app()->setLocale('fa-IR');

        $label = $this->dispatch(new CreatePostalLabels(['contact_ids' => $this->customers(1)->pluck('id')->all()]))->first();

        $response = $this->loginAs()->get(route('postal-labels.pdf', $label->id));

        $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->assertStringStartsWith('%PDF', $response->getContent());
    }

    public function testAnInvoiceLabelUsesTheInvoiceCustomerAndTheDefaultTemplate(): void
    {
        $this->enable();

        $invoice = Document::factory()->invoice()->create(['contact_name' => 'مشتری فاکتور', 'contact_city' => 'اصفهان']);

        $this->loginAs()
            ->get(route('invoices.show', $invoice->id))
            ->assertOk()
            ->assertSee(route('invoices.postal-label', $invoice->id), false);

        $print = $this->loginAs()
            ->get(route('invoices.postal-label', [$invoice->id, 'output' => 'print']))
            ->assertOk()
            ->assertSee('template-' . PostalLabels::defaultTemplate(), false);

        // Non-ASCII text is written as numeric entities, like the invoice print view.
        $html = html_entity_decode($print->getContent(), ENT_QUOTES, 'UTF-8');
        $this->assertStringContainsString('مشتری فاکتور', $html);
        $this->assertStringContainsString('اصفهان', $html);

        $this->loginAs()
            ->get(route('invoices.postal-label', $invoice->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        // Downloading does not store a label.
        $this->assertSame(0, PostalLabel::count());
    }

    public function testTheInvoiceButtonIsHiddenWhenDisabled(): void
    {
        $invoice = Document::factory()->invoice()->create();

        $this->loginAs()
            ->get(route('invoices.show', $invoice->id))
            ->assertOk()
            ->assertDontSee(route('invoices.postal-label', $invoice->id), false);
    }

    public function testCustomersBulkActionDownloadsLabelsForTheSelection(): void
    {
        $this->enable();

        $customers = $this->customers(2);

        $response = $this->loginAs()
            ->post(route('bulk-actions.action', ['group' => 'sales', 'type' => 'customers']), [
                'handle' => 'postal_labels',
                'selected' => $customers->pluck('id')->all(),
            ]);

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
    }

    public function testLabelListBulkDownload(): void
    {
        $this->enable();

        $labels = $this->dispatch(new CreatePostalLabels(['contact_ids' => $this->customers(2)->pluck('id')->all()]));

        $response = $this->loginAs()
            ->post(route('bulk-actions.action', ['group' => 'sales', 'type' => 'postalLabels']), [
                'handle' => 'download',
                'selected' => $labels->pluck('id')->all(),
            ]);

        $response->assertOk();
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
    }

    public function testApiCreatesListsAndDownloadsLabels(): void
    {
        $this->enable();

        $headers = ['Authorization' => 'Basic ' . base64_encode('test@company.com:123456')];

        $customers = $this->customers(2);

        $this->withHeaders($headers)
            ->postJson(route('api.postal-labels.store'), [
                'contact_ids' => $customers->pluck('id')->all(),
                'receiver_name' => 'API receiver',
                'receiver_address' => 'Somewhere 1',
            ])
            ->assertStatus(201)
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.2.receiver.name', 'API receiver');

        $this->withHeaders($headers)
            ->getJson(route('api.postal-labels.index'))
            ->assertOk()
            ->assertJsonCount(3, 'data');

        $this->withHeaders($headers)
            ->getJson(route('api.postal-labels.templates'))
            ->assertOk()
            ->assertJsonCount(count(PostalLabels::TEMPLATES), 'data');

        $label = PostalLabel::first();

        $this->withHeaders($headers)
            ->get(route('api.postal-labels.pdf', $label->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');

        $invoice = Document::factory()->invoice()->create();

        $this->withHeaders($headers)
            ->get(route('api.documents.postal-label', $invoice->id))
            ->assertOk()
            ->assertHeader('Content-Type', 'application/pdf');
    }

    public function testApiIsRefusedWhileDisabled(): void
    {
        $this->withExceptionHandling()
            ->withHeaders(['Authorization' => 'Basic ' . base64_encode('test@company.com:123456')])
            ->getJson(route('api.postal-labels.index'))
            ->assertStatus(403);
    }
}
