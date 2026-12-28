<?php

namespace Database\Seeds;

use App\Abstracts\Model;
use App\Jobs\Setting\CreateCurrency;
use App\Traits\Jobs;
use Illuminate\Database\Seeder;

class Currencies extends Seeder
{
    use Jobs;

    /**
     * Run the database seeds.
     *
     * @return void
     */
    public function run()
    {
        Model::unguard();

        $this->create();

        Model::reguard();
    }

    private function create()
    {
        $company_id = $this->command->argument('company');

        $code = config('money.defaults.currency', 'USD');

        $rows = [
            [
                'company_id' => $company_id,
                'name' => trans('demo.currencies.' . strtolower($code)),
                'code' => $code,
                'rate' => '1.00',
                'enabled' => '1',
                'precision' => currency($code)->getPrecision(),
                'symbol' => currency($code)->getSymbol(),
                'symbol_first' => currency($code)->isSymbolFirst(),
                'decimal_mark' => currency($code)->getDecimalMark(),
                'thousands_separator' => currency($code)->getThousandsSeparator(),
            ],
        ];

        // The rial can be selected next to the toman; ten rials are one toman.
        if ($code === 'IRT') {
            $rows[] = array_merge($rows[0], [
                'name' => trans('demo.currencies.irr'),
                'code' => 'IRR',
                'rate' => '10.00',
                'symbol' => currency('IRR')->getSymbol(),
            ]);
        }

        foreach ($rows as $row) {
            $row['created_from'] = 'core::seed';

            $this->dispatch(new CreateCurrency($row));
        }
    }
}
