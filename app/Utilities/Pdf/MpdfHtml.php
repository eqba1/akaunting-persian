<?php

namespace App\Utilities\Pdf;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;

/**
 * Rewrites the few layout patterns of the document print templates that mPDF cannot lay out, so the same
 * Blade templates serve the browser, dompdf and mPDF.
 *
 * mPDF ignores display:inline-block columns, attribute selectors (html[dir="rtl"], [class~="rtl:float-left"])
 * and floats nested in floats, and does not paint a background set on <thead>. The print templates build
 * their two-column rows and "label ………… value" lines from exactly those. Tables are what mPDF lays out
 * reliably, so those patterns become right-to-left tables. Nothing else in the document is touched.
 */
class MpdfHtml
{
    /** Widths the browser applies after every print.css rule (col-60 and col-40 are redefined as 50%). */
    protected const COLUMN_WIDTHS = [
        '100' => 100, '60' => 50, '58' => 58, '50' => 50, '42' => 42, '40' => 50, '33' => 33,
    ];

    protected const FLOAT_CLASSES = ['float-left', 'float-right', 'rtl:float-left', 'rtl:float-right', 'ltr:float-left', 'ltr:float-right'];

    /** Appended to the document head; only for mPDF. */
    public const STYLES = <<<'CSS'
<style type="text/css">
    table.mpdf-row { width: 100%; border-collapse: collapse; }
    table.mpdf-row > tr > td, table.mpdf-row td.mpdf-column { vertical-align: top; padding: 0; }
    table.mpdf-pair { width: 100%; border-collapse: collapse; }
    /* Table cells do not inherit the line's .text size and colour in mPDF; the print.css values are repeated. */
    table.mpdf-pair td { padding: 0 0 6px 0; vertical-align: top; font-size: 12px; color: #595959; }
    td.mpdf-label { text-align: right; }
    td.mpdf-value { text-align: left; }
</style>
CSS;

    public static function prepare(string $html): string
    {
        if (trim($html) === '') {
            return $html;
        }

        $dom = new DOMDocument('1.0', 'UTF-8');
        $previous = libxml_use_internal_errors(true);

        try {
            // The callers pass HTML with non-ASCII characters as numeric entities; the XML declaration keeps
            // any remaining UTF-8 intact.
            $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new DOMXPath($dom);

        static::columnsToTables($dom, $xpath);
        static::pairsToTables($dom, $xpath);
        static::headerBackgrounds($xpath);
        static::whiteText($xpath);
        static::rightColumns($xpath);

        $head = $xpath->query('//head')->item(0);

        if ($head instanceof DOMElement) {
            $fragment = $dom->createDocumentFragment();
            $fragment->appendXML(trim(self::STYLES));
            $head->appendChild($fragment);
        }

        $output = $dom->saveHTML();

        return preg_replace('/^<\?xml encoding="UTF-8">/', '', $output);
    }

    /** `div.row > div.col-NN` (two or more) → a right-to-left table with one cell per column. */
    protected static function columnsToTables(DOMDocument $dom, DOMXPath $xpath): void
    {
        foreach (iterator_to_array($xpath->query('//div[contains(concat(" ", normalize-space(@class), " "), " row ")]')) as $row) {
            $columns = static::elementChildren($row);

            if (count($columns) < 2) {
                continue;
            }

            $widths = [];

            foreach ($columns as $column) {
                $width = static::columnWidth($column);

                if ($column->tagName !== 'div' || $width === null) {
                    continue 2;
                }

                $widths[] = $width;
            }

            // Columns drawn from bordered or filled boxes (the classic template's number frame and rules) lose those
            // borders inside a table cell in mPDF, so they stay blocks, floated right. They are not nested floats.
            if (static::allColumns($columns, '33')) {
                static::floatColumns($dom, $row, $columns, $widths);

                continue;
            }

            $table = $dom->createElement('table');
            $table->setAttribute('class', 'mpdf-row');
            $table->setAttribute('dir', 'rtl');
            $tr = $dom->createElement('tr');
            $table->appendChild($tr);

            foreach ($columns as $index => $column) {
                $td = $dom->createElement('td');
                $td->setAttribute('class', 'mpdf-column');
                $td->setAttribute('width', $widths[$index] . '%');
                $td->setAttribute('valign', 'top');

                // mPDF aligns a cell's content by the cell, not by the blocks inside it (".right-column" is left-aligned in RTL).
                if ((new DOMXPath($dom))->query('descendant-or-self::*[contains(concat(" ", normalize-space(@class), " "), " right-column ")]', $column)->length) {
                    $td->setAttribute('align', 'left');
                    $td->setAttribute('style', 'text-align: left');
                }

                // The column keeps its classes (text size, alignment) but no longer floats or sets a width.
                $column->setAttribute('class', static::withoutClasses($column->getAttribute('class'), array_merge(self::FLOAT_CLASSES, ['col-' . static::columnNumber($column)])));
                $td->appendChild($column);
                $tr->appendChild($td);
            }

            $row->appendChild($table);
        }
    }

    /** @param array<int, DOMElement> $columns */
    protected static function allColumns(array $columns, string $number): bool
    {
        foreach ($columns as $column) {
            if (static::columnNumber($column) !== $number) {
                return false;
            }
        }

        return true;
    }

    /**
     * @param array<int, DOMElement> $columns
     * @param array<int, int> $widths
     */
    protected static function floatColumns(DOMDocument $dom, DOMElement $row, array $columns, array $widths): void
    {
        foreach ($columns as $index => $column) {
            $style = 'float: right; width: ' . $widths[$index] . '%';

            // A column holding only horizontal rules: the browser places them at mid-height of the frame beside them.
            $children = static::elementChildren($column);
            $rules_only = $children !== [] && count(array_filter($children, fn (DOMElement $child) => in_array('invoice-classic-line', static::classes($child), true))) === count($children);

            if ($rules_only) {
                $style .= '; padding-top: 22px';
            }

            $column->setAttribute('class', trim(static::withoutClasses($column->getAttribute('class'), array_merge(self::FLOAT_CLASSES, ['col-' . static::columnNumber($column)])) . ' mpdf-float-column'));
            $column->setAttribute('style', trim(rtrim($column->getAttribute('style'), '; ') . ($column->getAttribute('style') ? '; ' : '') . $style));
        }

        $clear = $dom->createElement('div');
        $clear->setAttribute('style', 'clear: both');
        $row->appendChild($clear);
    }

    /** A line of a floated label or value next to its counterpart → a two-cell table, label right, value left. */
    protected static function pairsToTables(DOMDocument $dom, DOMXPath $xpath): void
    {
        foreach (iterator_to_array($xpath->query('//p | //div[contains(concat(" ", normalize-space(@class), " "), " text ")]')) as $line) {
            $parts = static::elementChildren($line);

            if (count($parts) !== 2 || ! static::onlyWhitespaceBesides($line, $parts)) {
                continue;
            }

            [$first, $second] = $parts;

            if (! in_array($first->tagName, ['span', 'strong'], true) || ! in_array($second->tagName, ['span', 'strong'], true)) {
                continue;
            }

            $first_floats = static::floatSide($first);
            $second_floats = static::floatSide($second);

            if ($first_floats === null && $second_floats === null) {
                continue;
            }

            // In the right-to-left templates the label is on the right: either it floats right, or the value floats left.
            if ($first_floats === 'right' || $second_floats === 'left') {
                [$label, $value] = [$first, $second];
            } else {
                [$label, $value] = [$second, $first];
            }

            $table = $dom->createElement('table');
            $table->setAttribute('class', 'mpdf-pair');
            $table->setAttribute('dir', 'rtl');
            $tr = $dom->createElement('tr');
            $table->appendChild($tr);

            foreach ([['mpdf-label', $label], ['mpdf-value', $value]] as [$class, $part]) {
                $part->setAttribute('class', static::withoutClasses($part->getAttribute('class'), self::FLOAT_CLASSES));
                $td = $dom->createElement('td');
                $td->setAttribute('class', $class);
                $td->setAttribute('align', $class === 'mpdf-label' ? 'right' : 'left');
                $td->appendChild($part);
                $tr->appendChild($td);
            }

            while ($line->firstChild) {
                $line->removeChild($line->firstChild);
            }

            $line->appendChild($table);
        }
    }

    /** mPDF does not paint a background set on <thead>; each header cell gets it. */
    protected static function headerBackgrounds(DOMXPath $xpath): void
    {
        foreach ($xpath->query('//thead[@style]') as $thead) {
            if (! preg_match('/background-color\s*:\s*([^;!]+)/i', $thead->getAttribute('style'), $m)) {
                continue;
            }

            foreach ($xpath->query('.//td | .//th', $thead) as $cell) {
                $cell->setAttribute('style', rtrim($cell->getAttribute('style'), '; ') . ($cell->getAttribute('style') ? '; ' : '') . 'background-color: ' . trim($m[1]));
            }
        }
    }

    /** `.text-white` loses to `.print-template p` in mPDF's cascade; an inline colour wins. */
    protected static function whiteText(DOMXPath $xpath): void
    {
        foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " text-white ")]') as $element) {
            $element->setAttribute('style', rtrim($element->getAttribute('style'), '; ') . ($element->getAttribute('style') ? '; ' : '') . 'color: #ffffff');
        }
    }

    /** `.right-column` is aligned only through html[dir="rtl"] in print.css, which mPDF does not match. */
    protected static function rightColumns(DOMXPath $xpath): void
    {
        // The paragraphs inside do not inherit the alignment in mPDF's right-to-left mode, so they get it too.
        foreach ($xpath->query('//*[contains(concat(" ", normalize-space(@class), " "), " right-column ")] | //*[contains(concat(" ", normalize-space(@class), " "), " right-column ")]//p') as $element) {
            $element->setAttribute('style', rtrim($element->getAttribute('style'), '; ') . ($element->getAttribute('style') ? '; ' : '') . 'text-align: left');
        }
    }

    /** @return array<int, DOMElement> */
    protected static function elementChildren(DOMNode $node): array
    {
        $children = [];

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement) {
                $children[] = $child;
            }
        }

        return $children;
    }

    protected static function onlyWhitespaceBesides(DOMNode $node, array $elements): bool
    {
        foreach ($node->childNodes as $child) {
            if (! $child instanceof DOMElement && $child->nodeType === XML_TEXT_NODE && trim($child->textContent) !== '') {
                return false;
            }
        }

        return true;
    }

    protected static function classes(DOMElement $element): array
    {
        return preg_split('/\s+/', trim($element->getAttribute('class')), -1, PREG_SPLIT_NO_EMPTY);
    }

    protected static function columnNumber(DOMElement $element): ?string
    {
        foreach (static::classes($element) as $class) {
            if (preg_match('/^col-(\d+)$/', $class, $m)) {
                return $m[1];
            }
        }

        return null;
    }

    protected static function columnWidth(DOMElement $element): ?int
    {
        $number = static::columnNumber($element);

        return $number === null ? null : (self::COLUMN_WIDTHS[$number] ?? (int) $number);
    }

    protected static function floatSide(DOMElement $element): ?string
    {
        $classes = static::classes($element);

        if (array_intersect($classes, ['rtl:float-right', 'float-right'])) {
            return 'right';
        }

        if (array_intersect($classes, ['rtl:float-left', 'float-left'])) {
            return 'left';
        }

        return null;
    }

    protected static function withoutClasses(string $class, array $remove): string
    {
        return implode(' ', array_diff(preg_split('/\s+/', trim($class), -1, PREG_SPLIT_NO_EMPTY), $remove));
    }
}
