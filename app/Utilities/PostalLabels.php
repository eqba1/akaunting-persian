<?php

namespace App\Utilities;

use App\Models\Common\Media;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Postal labels: whether they are enabled, the built-in templates, the sender taken from the settings and
 * the rendering of a set of labels to HTML (browser print) or PDF.
 */
class PostalLabels
{
    /**
     * Built-in templates: how many labels fit on a page and on which paper.
     */
    public const TEMPLATES = [
        'post' => ['per_page' => 2, 'paper' => 'A4'],
        'express' => ['per_page' => 3, 'paper' => 'A4'],
        'grid' => ['per_page' => 4, 'paper' => 'A4'],
        'card' => ['per_page' => 1, 'paper' => 'A4'],
        'bordered' => ['per_page' => 3, 'paper' => 'A5'],
        'simple' => ['per_page' => 4, 'paper' => 'A4'],
    ];

    public const BUSINESS_TYPES = ['general', 'online_shop', 'retail', 'services'];

    public const ONLINE_SHOP = 'online_shop';

    /**
     * Whether postal labels are turned on for the current company.
     *
     * An explicit choice in the settings wins; until one is made, online shops have them on.
     */
    public static function enabled(): bool
    {
        $enabled = setting('postal_label.enabled');

        if ($enabled === null || $enabled === '') {
            return setting('company.business_type') === static::ONLINE_SHOP;
        }

        return (bool) $enabled;
    }

    /**
     * @return array<string, string> template key => translated name
     */
    public static function templates(): array
    {
        $templates = [];

        foreach (array_keys(static::TEMPLATES) as $key) {
            $templates[$key] = static::templateName($key);
        }

        return $templates;
    }

    public static function templateName(string $template): string
    {
        return trans('postal_labels.templates.' . $template);
    }

    public static function isTemplate(?string $template): bool
    {
        return ! empty($template) && array_key_exists($template, static::TEMPLATES);
    }

    public static function defaultTemplate(): string
    {
        $template = setting('postal_label.template');

        return static::isTemplate($template) ? $template : 'post';
    }

    /**
     * @return array<string, string> business type key => translated name
     */
    public static function businessTypes(): array
    {
        $types = [];

        foreach (static::BUSINESS_TYPES as $type) {
            $types[$type] = trans('postal_labels.business_types.' . $type);
        }

        return $types;
    }

    /**
     * Sender attributes from the postal label settings, falling back to the company details.
     */
    public static function sender(): array
    {
        $sender = [];

        foreach (['name', 'phone', 'address', 'city', 'state', 'zip_code'] as $field) {
            $value = setting('postal_label.sender_' . $field);

            $sender['sender_' . $field] = ($value !== null && $value !== '') ? $value : setting('company.' . $field);
        }

        return $sender;
    }

    /**
     * Texts and options shared by every label on a sheet.
     */
    public static function options(): array
    {
        return [
            'shop_name' => static::text('shop_name', setting('company.name')),
            'shipping_method' => static::text('shipping_method', trans('postal_labels.defaults.shipping_method')),
            'show_fragile' => (bool) setting('postal_label.show_fragile', '1'),
            'fragile_text' => static::text('fragile_text', trans('postal_labels.defaults.fragile_text')),
            'footer' => static::text('footer', trans('postal_labels.defaults.footer')),
            'website' => setting('postal_label.website'),
            'instagram' => setting('postal_label.instagram'),
            'whatsapp' => setting('postal_label.whatsapp'),
            'logo' => setting('postal_label.show_logo', '1') ? static::logo() : null,
            'print_date' => static::printDate(),
        ];
    }

    protected static function text(string $key, ?string $default): ?string
    {
        $value = setting('postal_label.' . $key);

        return ($value !== null && $value !== '') ? $value : $default;
    }

    /**
     * Today, with the weekday, in the company calendar ("پنجشنبه 13 دی 1403").
     */
    public static function printDate(): string
    {
        $now = Date::now();

        if (use_jalali()) {
            return Jalali::format($now, 'l j F Y', use_persian_digits());
        }

        return $now->translatedFormat('l j F Y');
    }

    /**
     * "state، city، address", leaving out the parts the address already starts with.
     */
    public static function formatAddress(?string $state, ?string $city, ?string $address): string
    {
        $address = trim((string) $address);
        $separator = language()->direction() === 'rtl' ? '، ' : ', ';
        $parts = [];

        foreach ([$state, $city] as $part) {
            $part = trim((string) $part);

            if ($part === '' || in_array($part, $parts, true) || Str::startsWith($address, $part) || Str::contains($address, $part . $separator)) {
                continue;
            }

            $parts[] = $part;
        }

        if ($address !== '') {
            $parts[] = $address;
        }

        return implode($separator, $parts);
    }

    /**
     * The company logo as a data URI, so the browser and mPDF read it the same way.
     */
    public static function logo(): ?string
    {
        $media = Media::find(setting('company.logo'));

        if (empty($media) || ! $media->fileExists()) {
            return null;
        }

        try {
            return 'data:image/png;base64,' . base64_encode((string) \Image::make($media->contents())->encode('png'));
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * A line icon as an SVG data URI.
     */
    public static function icon(string $name, string $color = '#111111'): string
    {
        $paths = [
            'home' => '<path d="M3 11l9-8 9 8"/><path d="M5 10v10h14V10"/><path d="M10 20v-6h4v6"/>',
            'pin' => '<path d="M12 21s-7-6.2-7-11.5a7 7 0 0 1 14 0C19 14.8 12 21 12 21z"/><circle cx="12" cy="9.5" r="2.5"/><path d="M8 21h8"/>',
            'arrows' => '<path d="M13 4l-8 8 8 8"/><path d="M20 4l-8 8 8 8"/>',
            'mailbox' => '<path d="M3 9a4 4 0 0 1 4-4h10a4 4 0 0 1 4 4v7H3z"/><path d="M7 5a4 4 0 0 1 4 4v7"/><path d="M5 9h4"/><path d="M12 16v5"/><path d="M14 9l3-3 3 3"/>',
            'fragile' => '<path d="M12 2L1.5 21h21z" fill="#e5e7eb"/><path d="M9 8h6l-.5 4a2.5 2.5 0 0 1-5 0z"/><path d="M12 14.5V18"/><path d="M10 18h4"/><path d="M12.5 8l-1.5 2h2l-1 2"/>',
            'globe' => '<circle cx="12" cy="12" r="9"/><path d="M3 12h18"/><path d="M12 3a14 14 0 0 1 0 18a14 14 0 0 1 0-18"/>',
            'instagram' => '<rect x="3" y="3" width="18" height="18" rx="5"/><circle cx="12" cy="12" r="4"/><circle cx="17.5" cy="6.5" r="1"/>',
            'whatsapp' => '<path d="M4 20l1.3-4A8.5 8.5 0 1 1 8.5 19z"/><path d="M9 8.5c0 3.5 3 6.5 6.5 6.5l1-1.5-2-1-1 .8a4 4 0 0 1-2.3-2.3l.8-1-1-2z"/>',
        ];

        // mPDF does not inherit fill and stroke from the root <svg>, so every shape carries its own.
        $shapes = preg_replace_callback('/<(path|circle|rect)\b([^>]*?)\/>/', function ($m) use ($color) {
            $attributes = $m[2];

            if (! str_contains($attributes, 'fill=')) {
                $attributes .= ' fill="none"';
            }

            return '<' . $m[1] . $attributes . ' stroke="' . $color . '" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"/>';
        }, $paths[$name] ?? '');

        $svg = '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24">' . $shapes . '</svg>';

        return 'data:image/svg+xml;base64,' . base64_encode($svg);
    }

    /**
     * The template a sheet is printed with: the requested one, else the first label's own, else the default.
     */
    public static function resolveTemplate(Collection $labels, ?string $template = null): string
    {
        if (static::isTemplate($template)) {
            return $template;
        }

        $own = optional($labels->first())->template;

        return static::isTemplate($own) ? $own : static::defaultTemplate();
    }

    /**
     * The HTML of a sheet of labels.
     *
     * @param  bool  $pdf  true when mPDF or dompdf lays the page out instead of a browser
     */
    public static function html(Collection $labels, ?string $template = null, bool $pdf = false): string
    {
        $template = static::resolveTemplate($labels, $template);
        $config = static::TEMPLATES[$template];

        $view = view('sales.postal_labels.print', [
            'labels' => $labels,
            'pages' => $labels->values()->chunk($config['per_page']),
            'template' => $template,
            'paper' => $config['paper'],
            'options' => static::options(),
            'pdf' => $pdf,
        ])->render();

        return mb_convert_encoding($view, 'HTML-ENTITIES', 'UTF-8');
    }

    /**
     * A PDF writer (mPDF for right-to-left languages, see App\Providers\Binding) loaded with the sheet.
     */
    public static function pdf(Collection $labels, ?string $template = null)
    {
        $template = static::resolveTemplate($labels, $template);

        $pdf = app('dompdf.wrapper');
        $pdf->setPaper(static::TEMPLATES[$template]['paper'], 'portrait');
        $pdf->loadHTML(static::html($labels, $template, true));

        return $pdf;
    }

    /**
     * Saves the PDF in the temp folder and returns its path, for downloads that need a file (bulk actions).
     */
    public static function storePdf(Collection $labels, ?string $template = null): string
    {
        $path = get_storage_path('app/temp/' . static::fileName($labels));

        static::pdf($labels, $template)->save($path);

        return $path;
    }

    public static function fileName(Collection $labels): string
    {
        $name = 'postal-labels';

        if ($labels->count() === 1) {
            $label = $labels->first();
            $slug = Str::slug((string) ($label->reference ?: $label->receiver_name), '-', language()->getShortCode());

            if ($slug !== '') {
                $name = 'postal-label-' . $slug;
            }
        }

        return $name . '-' . time() . '.pdf';
    }
}
