<?php

namespace App\Mcp;

/**
 * Read-only context for the client.
 */
class Resources
{
    public const COMPANY = 'akaunting://company';

    public static function list(): array
    {
        return [[
            'uri' => static::COMPANY,
            'name' => 'company',
            'title' => 'Company profile',
            'description' => 'The company this API key works in: name, address, default currency, calendar and invoice settings.',
            'mimeType' => 'application/json',
        ]];
    }

    public static function read(string $uri): ?array
    {
        if ($uri !== static::COMPANY) {
            return null;
        }

        return [
            'uri' => static::COMPANY,
            'mimeType' => 'application/json',
            'text' => json_encode(static::company(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT),
        ];
    }

    public static function company(): array
    {
        return [
            'id' => company_id(),
            'name' => setting('company.name'),
            'email' => setting('company.email'),
            'phone' => setting('company.phone'),
            'tax_number' => setting('company.tax_number'),
            'address' => setting('company.address'),
            'city' => setting('company.city'),
            'state' => setting('company.state'),
            'zip_code' => setting('company.zip_code'),
            'country' => setting('company.country'),
            'default_currency' => default_currency(),
            'calendar' => use_jalali() ? 'jalali' : 'gregorian',
            'locale' => setting('default.locale'),
            'invoice_payment_terms_days' => (int) setting('invoice.payment_terms', 0),
            'postal_labels_enabled' => \App\Utilities\PostalLabels::enabled(),
        ];
    }
}
