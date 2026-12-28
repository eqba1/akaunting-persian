<?php

namespace App\Utilities;

use App\Models\Common\Media;
use Illuminate\Support\Facades\Log;

/**
 * The current company's logo as an inline data URI, for public pages (signed invoice link,
 * payment result) where media routes need a login. Null when no readable logo is set, so the
 * page can fall back to the company name instead of Akaunting's placeholder.
 */
class CompanyLogo
{
    public static function dataUri(): ?string
    {
        static $cache = [];

        $company_id = company_id();

        if (array_key_exists($company_id, $cache)) {
            return $cache[$company_id];
        }

        $uri = null;

        try {
            $media = ($id = setting('company.logo')) ? Media::find($id) : null;

            if ($media && $media->fileExists()) {
                $mime = $media->mime_type ?: 'image/png';

                $uri = 'data:' . $mime . ';base64,' . base64_encode($media->contents());
            }
        } catch (\Throwable $e) {
            Log::info('Company ID: ' . $company_id . ' CompanyLogo exception: ' . $e->getMessage());
        }

        return $cache[$company_id] = $uri;
    }
}
