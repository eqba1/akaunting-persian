<?php

namespace Tests\Feature\Document;

use App\Events\Document\DocumentMarkedSent;
use App\Jobs\Document\CreateDocument;
use App\Models\Common\Contact;
use App\Models\Common\Item;
use App\Models\Document\Document;
use App\Traits\Tailwind;
use Illuminate\Support\Facades\DB;
use Tests\Feature\FeatureTestCase;

/**
 * The print templates draw the items header as white text on $backgroundColor. Documents created through
 * fixtures, the API, imports or recurring copies have documents.color = NULL; that must fall back to the
 * invoice colour setting/config instead of producing an empty background (an invisible header).
 */
class DocumentTemplateColorTest extends FeatureTestCase
{
    use Tailwind;

    protected function invoice(?string $color): Document
    {
        $contact = Contact::customer()->first();
        $item = Item::factory()->enabled()->create();

        $invoice = $this->dispatch(new CreateDocument(Document::factory()->invoice()->raw([
            'contact_id' => $contact->id, 'contact_name' => $contact->name, 'contact_email' => $contact->email,
            'status' => 'draft', 'currency_code' => default_currency(), 'currency_rate' => 1,
            'items' => [['type' => 'invoice', 'item_id' => $item->id, 'name' => 'Consulting line', 'quantity' => '1', 'price' => 100, 'currency' => default_currency(), 'tax_ids' => []]],
        ])));

        event(new DocumentMarkedSent($invoice));

        DB::table('documents')->where('id', $invoice->id)->update(['color' => $color]);

        return $invoice->fresh();
    }

    protected function useTemplate(string $template): void
    {
        setting()->forget('invoice.color');
        setting()->set('invoice.template', $template);
        setting()->save();
    }

    protected function itemsHeaderBackground(string $html): string
    {
        $pattern = '/<thead style="background-color:([^;]*?)\s*!important;/';

        $this->assertMatchesRegularExpression($pattern, $html);
        preg_match($pattern, $html, $m);

        return trim($m[1]);
    }

    public static function templates(): array
    {
        return [['default'], ['modern']];
    }

    /**
     * @dataProvider templates
     */
    public function testNullDocumentColorFallsBackToInvoiceColor(string $template): void
    {
        $this->useTemplate($template);
        $invoice = $this->invoice(null);
        $this->assertNull($invoice->color);

        $html = $this->loginAs()->get(route('invoices.print', $invoice->id))->assertOk()->getContent();

        $expected = $this->getHexCodeOfTailwindClass(config('setting.fallback.invoice.color'));
        $this->assertStringStartsWith('#', $expected);
        $this->assertSame($expected, $this->itemsHeaderBackground($html));
    }

    /**
     * @dataProvider templates
     */
    public function testDocumentColorIsKept(string $template): void
    {
        $this->useTemplate($template);
        $invoice = $this->invoice('red-500');

        $html = $this->loginAs()->get(route('invoices.print', $invoice->id))->assertOk()->getContent();

        $this->assertSame($this->getHexCodeOfTailwindClass('red-500'), $this->itemsHeaderBackground($html));
    }
}
