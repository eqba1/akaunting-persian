<?php

namespace Tests\Feature\Common;

use App\Events\Document\DocumentMarkedSent;
use App\Jobs\Document\CreateDocument;
use App\Models\Common\Contact;
use App\Models\Common\Item;
use App\Models\Document\Document;
use Illuminate\Support\Facades\DB;
use Tests\Feature\FeatureTestCase;

/**
 * Right-to-left PDFs are produced by an engine that applies the Unicode bidi algorithm and OpenType
 * shaping (mPDF with Vazirmatn). dompdf has neither, so Persian came out reversed and unjoined.
 * Left-to-right languages keep dompdf.
 *
 * Word order and letter joining are checked on the real output in tests/e2e/specs/41-invoice-pdf-rtl.spec.ts
 * (pdfjs); here the engine, the embedded font and the responses are checked for every PDF route.
 */
class InvoicePdfRtlTest extends FeatureTestCase
{
    protected function useLocale(string $locale): void
    {
        DB::table('users')->where('id', $this->user->id)->update(['locale' => $locale]);
        $this->user->refresh();
    }

    protected function invoice(): Document
    {
        $contact = Contact::where('email', 'customer@company.com')->firstOrFail();
        $item = Item::factory()->enabled()->create(['name' => 'خدمات مشاوره']);

        $invoice = $this->dispatch(new CreateDocument(Document::factory()->invoice()->raw([
            'contact_id' => $contact->id,
            'contact_name' => 'شرکت بازرگانی آلفا',
            'contact_email' => $contact->email,
            'currency_code' => default_currency(),
            'currency_rate' => 1,
            'status' => 'draft',
            'items' => [[
                'type' => Document::INVOICE_TYPE,
                'item_id' => $item->id,
                'name' => 'خدمات مشاوره',
                'quantity' => '1',
                'price' => 1000000,
                'currency' => default_currency(),
                'tax_ids' => [],
            ]],
        ])));

        event(new DocumentMarkedSent($invoice));

        return $invoice->fresh();
    }

    protected function producer(string $pdf): string
    {
        if (! preg_match('/\/Producer\s*\((.*?)\)\s*\//s', $pdf, $m)) {
            return '';
        }

        // PDF text strings may be UTF-16BE with a byte-order mark (dompdf writes them that way).
        return str_starts_with($m[1], "\xFE\xFF") ? mb_convert_encoding(substr($m[1], 2), 'UTF-8', 'UTF-16BE') : $m[1];
    }

    public function testPersianInvoicePdfUsesAnEngineWithBidiAndShapingAndEmbedsVazirmatn(): void
    {
        $this->useLocale('fa-IR');
        $invoice = $this->invoice();

        $response = $this->loginAs()->get(route('invoices.pdf', $invoice->id));

        $response->assertOk();
        $this->assertStringStartsWith('application/pdf', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('attachment; filename=', (string) $response->headers->get('Content-Disposition'));

        $pdf = $response->getContent();
        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertMatchesRegularExpression('/^mPDF\b/', $this->producer($pdf), 'producer: ' . $this->producer($pdf));
        $this->assertMatchesRegularExpression('/\/FontName\s*\/[A-Z]{6}\+Vazirmatn/', $pdf);
    }

    public function testEnglishInvoicePdfKeepsDompdf(): void
    {
        $this->useLocale('en-GB');
        $invoice = $this->invoice();

        $pdf = $this->loginAs()->get(route('invoices.pdf', $invoice->id))->assertOk()->getContent();

        $this->assertStringStartsWith('%PDF-', $pdf);
        $this->assertMatchesRegularExpression('/^dompdf\b/', $this->producer($pdf), 'producer: ' . $this->producer($pdf));
    }

    public function testEmailAttachmentPdfIsWrittenByTheRtlEngine(): void
    {
        $this->useLocale('fa-IR');
        $invoice = $this->invoice();

        $this->loginAs()->get(route('invoices.show', $invoice->id))->assertOk();

        // The e-mail attachment path (storeDocumentPdfAndGetPath) writes the file to disk.
        $path = (new class {
            use \App\Traits\Documents;
        })->storeDocumentPdfAndGetPath($invoice);

        try {
            $pdf = file_get_contents($path);
            $this->assertStringStartsWith('%PDF-', $pdf);
            $this->assertMatchesRegularExpression('/^mPDF\b/', $this->producer($pdf), 'producer: ' . $this->producer($pdf));
        } finally {
            @unlink($path);
        }
    }
}
