<?php

namespace App\Utilities\Pdf;

use Illuminate\Filesystem\Filesystem;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;
use Mpdf\Config\ConfigVariables;
use Mpdf\Config\FontVariables;
use Mpdf\Mpdf;
use Mpdf\Output\Destination;

/**
 * PDF writer for right-to-left languages, with the same methods the application calls on
 * Barryvdh\DomPDF\PDF (loadHTML, setPaper, output, save, download, stream).
 *
 * dompdf applies neither the Unicode bidi algorithm nor OpenType shaping, so Persian was drawn left to right
 * with unjoined letters. mPDF does both when the font is registered with useOTL.
 */
class MpdfWrapper
{
    /** Vazirmatn, the font the print layout uses; it has the GDEF, GSUB and GPOS tables OTL needs. */
    public const FONT = 'vazirmatn';

    protected string $html = '';

    protected string|array $format = 'A4';

    protected string $orientation = 'P';

    public function __construct(protected Filesystem $files)
    {
    }

    public function loadHTML(string $string, ?string $encoding = null): self
    {
        $this->html = $string;

        return $this;
    }

    /**
     * @param  string|array  $paper  A size name ("A4") or dompdf's [x0, y0, width, height] in points
     */
    public function setPaper($paper, string $orientation = 'portrait'): self
    {
        if (is_array($paper) && count($paper) === 4) {
            // Points to millimetres.
            $paper = [round($paper[2] * 25.4 / 72, 2), round($paper[3] * 25.4 / 72, 2)];
        }

        $this->format = $paper;
        $this->orientation = strtolower($orientation) === 'landscape' ? 'L' : 'P';

        return $this;
    }

    /** Accepted for compatibility with the dompdf wrapper; dompdf options do not apply to mPDF. */
    public function setOption($attribute, $value = null): self
    {
        return $this;
    }

    public function setOptions(array $options, bool $mergeWithDefaults = false): self
    {
        return $this;
    }

    public function output(array $options = []): string
    {
        $mpdf = $this->make();

        // Invoice HTML with many lines exceeds PCRE's default backtrack limit inside mPDF's parser,
        // which silently drops content. Raised for this render only.
        $limit = ini_get('pcre.backtrack_limit');
        ini_set('pcre.backtrack_limit', (string) max((int) $limit, 5_000_000));

        try {
            // The print templates' floated columns and label/value lines become tables mPDF can lay out.
            $html = $this->html;
            // mPDF does not position a nested fixed footer like a browser does.
            if (preg_match('/<div class="shop-footer"[^>]*>(.*?)<\/div>/s', $html, $footer)) {
                $mpdf->SetHTMLFooter('<div style="text-align:center;font-size:9px;color:#666">' . $footer[1] . '</div>');
                $html = str_replace($footer[0], '', $html);
            }
            $mpdf->WriteHTML(MpdfHtml::prepare($html));

            return $mpdf->Output('', Destination::STRING_RETURN);
        } finally {
            ini_set('pcre.backtrack_limit', (string) $limit);
        }
    }

    public function save(string $filename, ?string $disk = null): self
    {
        if ($disk !== null) {
            Storage::disk($disk)->put($filename, $this->output());
        } else {
            $this->files->put($filename, $this->output());
        }

        return $this;
    }

    public function download(string $filename = 'document.pdf'): Response
    {
        return $this->response($filename, 'attachment');
    }

    public function stream(string $filename = 'document.pdf'): Response
    {
        return $this->response($filename, 'inline');
    }

    protected function response(string $filename, string $disposition): Response
    {
        $output = $this->output();

        return new Response($output, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => $disposition . '; filename="' . $filename . '"',
            'Content-Length' => strlen($output),
        ]);
    }

    protected function make(): Mpdf
    {
        $temp = storage_path('app/temp/mpdf');
        $this->files->ensureDirectoryExists($temp);

        $config = (new ConfigVariables())->getDefaults();
        $fonts = (new FontVariables())->getDefaults();

        $format = is_array($this->format) ? $this->format : $this->format . ($this->orientation === 'L' ? '-L' : '');

        $mpdf = new Mpdf([
            'mode' => 'utf-8',
            'format' => $format,
            'orientation' => $this->orientation,
            'tempDir' => $temp,
            'fontDir' => array_merge($config['fontDir'], [base_path('public/vendor/vazirmatn/fonts')]),
            'fontdata' => $fonts['fontdata'] + [
                self::FONT => [
                    'R' => 'Vazirmatn-Regular.ttf',
                    'B' => 'Vazirmatn-Bold.ttf',
                    'useOTL' => 0xFF,
                    'useKashida' => 75,
                ],
            ],
            'default_font' => self::FONT,
            'directionality' => 'rtl',
            // Keep the font the stylesheet asks for; automatic language fonts would replace Vazirmatn.
            'autoScriptToLang' => false,
            'autoLangToFont' => false,
            'margin_left' => 10,
            'margin_right' => 10,
            'margin_top' => 10,
            'margin_bottom' => 10,
        ]);

        // Relative image and stylesheet URLs in the print layout resolve against the application URL.
        $mpdf->SetBasePath(rtrim((string) config('app.url'), '/') . '/');

        return $mpdf;
    }
}
