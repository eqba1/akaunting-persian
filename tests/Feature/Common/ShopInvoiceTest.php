<?php

namespace Tests\Feature\Common;

use App\Jobs\Document\CreateDocument;
use App\Models\Document\Document;

class ShopInvoiceTest extends InvoicePdfRtlTest
{
    public function testShopTemplateRendersBuyerSignaturesAndPdf(): void
    {
        $this->useLocale('fa-IR');
        $invoice = $this->invoice();
        $invoice->template = 'shop';
        $invoice->save();
        $html = $this->loginAs()->get(route('invoices.print', $invoice->id))->assertOk();
        $html->assertSee('shop-buyer');
        $decoded = html_entity_decode($html->getContent());
        $this->assertStringContainsString('<strong data-testid="shop-document-title">' . trans_choice('general.invoices', 1) . '</strong>', $decoded);
        $this->assertStringContainsString('امضای خریدار', $decoded);
        $this->assertStringContainsString('امضای فروشنده', $decoded);
        $html->assertDontSee('اسناد دریافتی')->assertDontSee('Mohsensoft');
        $pdf = $this->get(route('invoices.pdf', $invoice->id))->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertMatchesRegularExpression('/^mPDF\\b/', $this->producer($pdf));
        
    }

    public function testShopIsOfferedForInvoicesAndBills(): void
    {
        $catalog = new class { use \App\Traits\Documents; };
        $this->assertContains('shop', $catalog->getDocumentTemplates('invoice')->pluck('id'));
        $this->assertContains('shop', $catalog->getDocumentTemplates('bill')->pluck('id'));
    }

    public function testShopTemplateRendersAReadableBillWithVendorAndCompanyDetails(): void
    {
        $this->useLocale('fa-IR');

        $bill = $this->dispatch(new CreateDocument(Document::factory()->bill()->items()->raw()));
        $bill->template = 'shop';
        $bill->save();

        $response = $this->loginAs()->get(route('bills.print', $bill->id))->assertOk();
        $decoded = html_entity_decode($response->getContent());

        $this->assertStringContainsString('data-testid="shop-invoice"', $decoded);
        $this->assertStringContainsString('<strong data-testid="shop-document-title">' . trans_choice('general.bills', 1) . '</strong>', $decoded);
        $this->assertStringContainsString($bill->contact_name, $decoded);
        $this->assertStringContainsString((string) setting('company.name'), $decoded);
        $this->assertStringContainsString('امضای خریدار', $decoded);
        $this->assertStringContainsString('امضای فروشنده', $decoded);

        $pdf = $this->get(route('bills.pdf', $bill->id))->assertOk()->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
    }
}
