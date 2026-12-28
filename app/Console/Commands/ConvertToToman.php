<?php

namespace App\Console\Commands;

use App\Models\Common\Company;
use App\Utilities\Toman;
use Illuminate\Console\Command;
use Throwable;

/**
 * Turns a company's rial records into tomans and makes the toman its default currency.
 * Without --force everything runs in a transaction that is rolled back, so the report shows real figures.
 */
class ConvertToToman extends Command
{
    protected $signature = 'currency:to-toman {company : Company id}
                            {--force : Write the changes; without it nothing is saved}
                            {--rial-per-toman= : Use this rate for rial records instead of the rate stored on them}';

    protected $description = 'Convert the rial records of a company to tomans';

    public function handle(Toman $toman): int
    {
        $company = Company::find((int) $this->argument('company'));

        if (! $company) {
            $this->error('Company not found.');

            return self::INVALID;
        }

        $rate = $this->option('rial-per-toman');

        if ($rate !== null && (! is_numeric($rate) || $rate <= 0)) {
            $this->error('--rial-per-toman must be a positive number, for example 10.');

            return self::INVALID;
        }

        $company->makeCurrent(true);

        try {
            $report = $toman->convert((int) $company->id, (bool) $this->option('force'), $rate === null ? null : (float) $rate);
        } catch (Throwable $e) {
            $this->error('Nothing was changed: ' . $e->getMessage());

            return self::FAILURE;
        } finally {
            Company::forgetCurrent();
        }

        $this->line('Stored rial rate: ' . $report['stored_rate'] . ' rial per toman' . ($report['stored_rate'] == 10 ? '' : ' (the real rate is 10; check the amounts below)'));
        $this->table(['Records', 'Converted'], collect($report['records'])->map(fn ($count, $name) => [$name, $count])->values());
        $this->table(['Account', 'Before', 'After'], $report['accounts']);
        $this->info($this->option('force')
            ? 'Done. The default currency is now the toman; the rial can still be selected.'
            : 'Dry run: nothing was saved. Back up the database, then run again with --force.');

        return self::SUCCESS;
    }
}
