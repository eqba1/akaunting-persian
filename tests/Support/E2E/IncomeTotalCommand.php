<?php

namespace Tests\Support\E2E;

use App\Models\Common\Company;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Reference total for dashboard checks: income between two calendar dates, summed straight from the
 * transactions table (not through widgets or date helpers) and converted to the company currency.
 */
class IncomeTotalCommand extends Command
{
    protected $signature = 'e2e:income-total {company : company id} {start : Y-m-d} {end : Y-m-d}';

    protected $description = 'Sum income transactions in a date range (e2e only)';

    public function handle(): int
    {
        $start = (string) $this->argument('start');
        $end = (string) $this->argument('end');

        foreach ([$start, $end] as $date) {
            if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $date)) {
                $this->error('dates must be Y-m-d');

                return self::INVALID;
            }
        }

        $company = Company::find((int) $this->argument('company'));

        if (! $company) {
            $this->error('company not found');

            return self::FAILURE;
        }

        // Income rows as the cash-flow widget counts them: every income type except transfers.
        $rows = DB::table('transactions')
            ->where('company_id', $company->id)
            ->whereNull('deleted_at')
            ->where('type', 'like', 'income%')
            ->where('type', 'not like', '%-transfer')
            ->where('paid_at', '>=', $start . ' 00:00:00')
            ->where('paid_at', '<=', $end . ' 23:59:59');

        $types = (clone $rows)->distinct()->pluck('type')->all();
        $total = (clone $rows)->sum(DB::raw('amount / currency_rate'));

        $this->line(json_encode(['total' => (int) round((float) $total), 'types' => $types]));

        return self::SUCCESS;
    }
}
