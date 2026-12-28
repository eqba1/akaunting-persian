<?php

namespace Tests\Support\E2E;

use App\Models\Common\Company;
use App\Utilities\Jalali;
use Illuminate\Console\Command;

/**
 * Switches a company setting that has no screen of its own, for browser tests that must see
 * both variants (the calendar). Only the keys listed here can be changed.
 */
class SettingCommand extends Command
{
    protected const ALLOWED = [
        'localisation.calendar' => [Jalali::JALALI, Jalali::GREGORIAN],
        // Invoice print template, so PDF tests can cover every template.
        'invoice.template' => ['default', 'classic', 'modern'],
    ];

    protected $signature = 'e2e:setting {company : company id} {key} {value}';

    protected $description = 'Change an allowed company setting (e2e only)';

    public function handle(): int
    {
        $key = (string) $this->argument('key');
        $value = (string) $this->argument('value');

        if (! isset(self::ALLOWED[$key]) || ! in_array($value, self::ALLOWED[$key], true)) {
            $this->error('setting not allowed: ' . $key . '=' . $value);

            return self::INVALID;
        }

        $company = Company::find((int) $this->argument('company'));

        if (! $company) {
            $this->error('company not found');

            return self::FAILURE;
        }

        $company->makeCurrent(true);

        setting()->set($key, $value);
        setting()->save();

        Jalali::forget();

        $this->line($key . '=' . $value);

        return self::SUCCESS;
    }
}
