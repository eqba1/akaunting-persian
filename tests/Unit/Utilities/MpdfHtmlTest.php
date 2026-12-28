<?php

namespace Tests\Unit\Utilities;

use App\Utilities\Pdf\MpdfHtml;
use DOMDocument;
use DOMXPath;
use PHPUnit\Framework\TestCase;

class MpdfHtmlTest extends TestCase
{
    protected function xpath(string $html): DOMXPath
    {
        $dom = new DOMDocument();
        libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html);
        libxml_clear_errors();

        return new DOMXPath($dom);
    }

    protected function page(string $body): string
    {
        return '<!DOCTYPE html><html dir="rtl" lang="fa-IR"><head><title>t</title></head><body>' . $body . '</body></html>';
    }

    public function testTwoColumnRowBecomesARightToLeftTableWithTheBrowserWidths(): void
    {
        $html = MpdfHtml::prepare($this->page(
            '<div class="row top-spacing clearfix" style="background-color:#333">'
            . '<div class="col-60 ltr:float-left rtl:float-right"><div class="text">مشتری</div></div>'
            . '<div class="col-40 ltr:float-right rtl:float-left"><div class="text right-column">فاکتور</div></div>'
            . '</div>'
        ));

        $x = $this->xpath($html);
        $cells = $x->query('//div[contains(@class,"row")]/table[@class="mpdf-row"][@dir="rtl"]/tr/td');

        $this->assertSame(2, $cells->length);
        $this->assertSame('50%', $cells->item(0)->getAttribute('width'));
        $this->assertSame('مشتری', trim($cells->item(0)->textContent));
        $this->assertSame('فاکتور', trim($cells->item(1)->textContent));
        $this->assertSame('', $cells->item(0)->getAttribute('align'));
        $this->assertSame('left', $cells->item(1)->getAttribute('align'));
        // The row keeps its own background; the columns keep their other classes but no floats.
        $this->assertSame('background-color:#333', $x->query('//div[contains(@class,"row")]')->item(0)->getAttribute('style'));
        $this->assertStringNotContainsString('float', $x->query('//td/div')->item(0)->getAttribute('class'));
    }

    public function testClassicThreeColumnRowStaysFloatedBlocksSoFramesKeepTheirBorders(): void
    {
        $html = MpdfHtml::prepare($this->page(
            '<div class="row mt-2">'
            . '<div class="col-33"><div class="invoice-classic-line mb-1 mt-4"></div><div class="invoice-classic-line"></div></div>'
            . '<div class="col-33"><div class="invoice-classic-frame" style="border: 1px solid #55588b"><div class="text">INV-1</div></div></div>'
            . '<div class="col-33"><div class="invoice-classic-line mb-1 mt-4"></div><div class="invoice-classic-line"></div></div>'
            . '</div>'
        ));

        $x = $this->xpath($html);
        $columns = $x->query('//div[contains(@class,"mpdf-float-column")]');

        $this->assertSame(0, $x->query('//table[@class="mpdf-row"]')->length);
        $this->assertSame(3, $columns->length);
        $this->assertStringContainsString('float: right; width: 33%; padding-top: 22px', $columns->item(0)->getAttribute('style'));
        $this->assertStringNotContainsString('padding-top', $columns->item(1)->getAttribute('style'));
        $this->assertSame(1, $x->query('//div[contains(@class,"invoice-classic-frame")]')->length);
        $this->assertSame('clear: both', $x->query('//div[contains(@class,"row")]/div[last()]')->item(0)->getAttribute('style'));
    }

    public function testLabelAndValueLinesBecomeTwoCellTables(): void
    {
        $html = MpdfHtml::prepare($this->page(
            '<p class="mb-0"><span class="font-semibold spacing">شماره فاکتور:</span> <span class="ltr:float-right rtl:float-left spacing">INV-1</span></p>'
            . '<div class="text py-1"><span class="ltr:float-left rtl:float-right font-semibold">جمع کل:</span> <span>1,000 ریال</span></div>'
        ));

        $x = $this->xpath($html);
        $labels = $x->query('//table[@class="mpdf-pair"]//td[@class="mpdf-label"]');
        $values = $x->query('//table[@class="mpdf-pair"]//td[@class="mpdf-value"]');

        $this->assertSame(['شماره فاکتور:', 'جمع کل:'], [trim($labels->item(0)->textContent), trim($labels->item(1)->textContent)]);
        $this->assertSame(['INV-1', '1,000 ریال'], [trim($values->item(0)->textContent), trim($values->item(1)->textContent)]);
        $this->assertSame('font-semibold spacing', $labels->item(0)->firstChild->getAttribute('class'));
    }

    public function testHeaderBackgroundMovesToCellsAndWhiteTextIsInline(): void
    {
        $html = MpdfHtml::prepare($this->page(
            '<table class="lines"><thead style="background-color:#55588b !important; -webkit-print-color-adjust: exact;"><tr>'
            . '<td class="item text-white">کالاها</td><td class="total text-white">مبلغ</td></tr></thead><tbody><tr><td>a</td><td>b</td></tr></tbody></table>'
        ));

        $x = $this->xpath($html);

        foreach ($x->query('//thead//td') as $cell) {
            $this->assertStringContainsString('background-color: #55588b', $cell->getAttribute('style'));
            $this->assertStringContainsString('color: #ffffff', $cell->getAttribute('style'));
        }

        $this->assertSame('', $x->query('//tbody//td')->item(0)->getAttribute('style'));
    }

    public function testRightColumnIsLeftAlignedInline(): void
    {
        $html = MpdfHtml::prepare($this->page('<div class="text text-white p-modern right-column"><p>شرکت آلفا</p></div>'));

        $style = $this->xpath($html)->query('//div[contains(@class,"right-column")]')->item(0)->getAttribute('style');

        $this->assertStringContainsString('text-align: left', $style);
        $this->assertStringContainsString('color: #ffffff', $style);
        $this->assertStringContainsString('text-align: left', $this->xpath($html)->query('//div[contains(@class,"right-column")]//p')->item(0)->getAttribute('style'));
    }

    public function testOtherMarkupIsLeftAlone(): void
    {
        $body = '<table><tr><td style="width:30%">برچسب</td><td>مقدار</td></tr></table>'
            . '<div class="row"><div class="col-100"><h3>عنوان</h3></div></div>'
            . '<p>متن <span>ساده</span> <span>بدون شناور</span></p>';

        $html = MpdfHtml::prepare($this->page($body));
        $x = $this->xpath($html);

        $this->assertSame(0, $x->query('//table[@class="mpdf-row" or @class="mpdf-pair"]')->length);
        $this->assertSame('width:30%', $x->query('//td')->item(0)->getAttribute('style'));
        $this->assertStringContainsString('table.mpdf-row', $html);
    }
}
