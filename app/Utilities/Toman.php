<?php

namespace App\Utilities;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Moves one company from rial records to toman records, keeping its books balanced.
 *
 * A rial amount becomes amount x K / rate: rate is the one stored on the record (rial per default unit)
 * and K the number of tomans in the old default unit. Reports already add amounts up with that same rate,
 * so every total stays what it was, only expressed in tomans.
 */
class Toman
{
    /** Tables whose rows carry their own currency_code, amount columns and (sometimes) currency_rate. */
    protected const RECORDS = [
        'transactions' => ['amount'],
        'documents' => ['amount'],
        'cheques' => ['amount'],
        'cheque_vouchers' => ['cash_amount', 'transfer_amount', 'discount', 'total'],
        'accounts' => ['opening_balance'],
        'contacts' => [],
        'bank_transfer_submissions' => ['amount'],
        'document_payment_requests' => ['amount'],
        'cheque_intermediate_accounts' => [],
    ];

    /** Rows without a currency of their own: table => [parent table, foreign key, amount columns]. */
    protected const CHILDREN = [
        'transaction_taxes' => ['transactions', 'transaction_id', ['amount']],
        'document_items' => ['documents', 'document_id', ['price', 'total', 'tax']],
        'document_item_taxes' => ['documents', 'document_id', ['amount']],
        'document_totals' => ['documents', 'document_id', ['amount']],
        'cheque_voucher_documents' => ['cheque_vouchers', 'voucher_id', ['amount']],
        'reconciliations' => ['accounts', 'account_id', ['closing_balance']],
        'cheque_bank_details' => ['accounts', 'account_id', ['blocked_amount']],
    ];

    protected int $company;

    protected float $unit;

    protected float $rial;

    protected ?float $override;

    protected array $counts = [];

    public function convert(int $company_id, bool $write, ?float $rial_per_toman = null): array
    {
        $this->company = $company_id;
        $this->override = $rial_per_toman;
        $this->counts = [];

        $default = $this->setting();
        $rates = DB::table('currencies')->where('company_id', $company_id)->whereNull('deleted_at')->pluck('rate', 'code');

        if (! in_array($default, ['IRR', 'IRT'], true)) {
            throw new RuntimeException('the default currency is ' . $default . ', not the rial or the toman.');
        }

        // Tomans in one old default unit, and rials in one old default unit.
        $this->unit = $default === 'IRT' ? 1.0 : ((float) ($rates['IRT'] ?? 0) ?: 0.1);
        $this->rial = $default === 'IRR' ? 1.0 : ((float) ($rates['IRR'] ?? 0) ?: 10.0);


        DB::beginTransaction();

        try {
            $accounts = $this->balances();

            foreach (self::CHILDREN as $table => [$parent, $key, $columns]) {
                $this->children($table, $parent, $key, $columns);
            }

            $this->fixedDiscounts();

            foreach (self::RECORDS as $table => $columns) {
                $this->records($table, $columns);
            }

            $this->defaultUnitAmounts();
            $this->currencies($default);

            $after = $this->balances();
            $report = [];

            foreach ($accounts as $id => $row) {
                $report[] = [$row['name'], $row['text'], $after[$id]['text']];
            }

            $write ? DB::commit() : DB::rollBack();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        if ($write) {
            Cache::flush();
        }

        return [
            'stored_rate' => round($this->rial / $this->unit, 4),
            'records' => array_filter($this->counts),
            'accounts' => $report,
        ];
    }

    /** Ten rials are one toman, whichever of the two is the default: sets the rate of the other one. */
    public static function syncRates(int $company_id, string $default): void
    {
        if ($other = ['IRT' => ['IRR', 10], 'IRR' => ['IRT', 0.1]][$default] ?? null) {
            \App\Models\Setting\Currency::withoutGlobalScopes()->where('company_id', $company_id)
                ->where('code', $other[0])->update(['rate' => $other[1]]);
        }
    }

    /** Toman value of one rial for a row with this rate. */
    protected function factor(?float $rate): float
    {
        return $this->override ? 1 / $this->override : $this->unit / ($rate ?: $this->rial);
    }

    protected function rates(string $table): array
    {
        return Schema::hasColumn($table, 'currency_rate')
            ? DB::table($table)->where('company_id', $this->company)->where('currency_code', 'IRR')->distinct()->pluck('currency_rate')->all()
            : [null];
    }

    protected function rialRows(string $table, $rate)
    {
        return DB::table($table)->where($table . '.company_id', $this->company)->where($table . '.currency_code', 'IRR')
            ->when($rate !== null, fn ($query) => $query->where($table . '.currency_rate', $rate));
    }

    protected function records(string $table, array $columns): void
    {
        if (! Schema::hasTable($table)) {
            return;
        }

        $has_rate = Schema::hasColumn($table, 'currency_rate');

        foreach ($this->rates($table) as $rate) {
            $this->counts[$table] = ($this->counts[$table] ?? 0) + $this->rialRows($table, $rate)
                ->update($this->multiply($columns, $this->factor($rate)) + ['currency_code' => 'IRT'] + ($has_rate ? ['currency_rate' => 1] : []));
        }

        // Rates of the untouched rows were relative to the old default currency.
        if ($has_rate && $this->unit != 1.0) {
            DB::table($table)->where('company_id', $this->company)->where('currency_code', '!=', 'IRT')
                ->update(['currency_rate' => DB::raw('currency_rate / ' . $this->number($this->unit))]);
        }

        if ($has_rate) {
            DB::table($table)->where('company_id', $this->company)->where('currency_code', 'IRT')->update(['currency_rate' => 1]);
        }
    }

    protected function children(string $table, string $parent, string $key, array $columns): void
    {
        if (! Schema::hasTable($table) || ! Schema::hasTable($parent)) {
            return;
        }

        foreach ($this->rates($parent) as $rate) {
            $this->counts[$table] = ($this->counts[$table] ?? 0) + DB::table($table)->where('company_id', $this->company)
                ->whereIn($key, $this->rialRows($parent, $rate)->select($parent . '.id'))
                ->update($this->multiply($columns, $this->factor($rate)));
        }
    }

    /** A discount is an amount only when its type is "fixed"; otherwise it is a percentage. */
    protected function fixedDiscounts(): void
    {
        foreach ($this->rates('documents') as $rate) {
            $change = $this->multiply(['discount_rate'], $this->factor($rate));

            DB::table('document_items')->where('company_id', $this->company)->where('discount_type', 'fixed')
                ->whereIn('document_id', $this->rialRows('documents', $rate)->select('documents.id'))->update($change);
            $this->rialRows('documents', $rate)->where('discount_type', 'fixed')->update($change);
        }
    }

    /** Item prices and fixed taxes have no currency: they are in the company's default one. */
    protected function defaultUnitAmounts(): void
    {
        if ($this->unit == 1.0) {
            return;
        }

        $factor = $this->override ? 1 / $this->override : $this->unit;

        $this->counts['items'] = DB::table('items')->where('company_id', $this->company)
            ->update($this->multiply(['sale_price', 'purchase_price'], $factor));
        $this->counts['fixed taxes'] = DB::table('taxes')->where('company_id', $this->company)->where('type', 'fixed')
            ->update($this->multiply(['rate'], $factor));
    }

    protected function currencies(string $default): void
    {
        $table = fn () => DB::table('currencies')->where('company_id', $this->company)->whereNull('deleted_at');

        if ($this->unit != 1.0) {
            $table()->whereNotIn('code', ['IRR', 'IRT'])->update(['rate' => DB::raw('rate / ' . $this->number($this->unit))]);
        }

        foreach (['IRT' => 1, 'IRR' => 10] as $code => $rate) {
            $values = ['rate' => $rate, 'enabled' => 1, 'precision' => 0, 'symbol' => $code === 'IRT' ? 'تومان' : 'ریال',
                'symbol_first' => 0, 'decimal_mark' => '.', 'thousands_separator' => ',', 'updated_at' => now()];

            if (! $table()->where('code', $code)->update($values)) {
                DB::table('currencies')->insert($values + ['company_id' => $this->company, 'code' => $code,
                    'name' => $code === 'IRT' ? 'تومان ایران' : 'ریال ایران', 'created_at' => now()]);
            }
        }

        if ($default !== 'IRT') {
            DB::table('settings')->updateOrInsert(['company_id' => $this->company, 'key' => 'default.currency'], ['value' => 'IRT']);
        }
    }

    protected function balances(): array
    {
        $rows = [];

        foreach (DB::table('accounts')->where('company_id', $this->company)->whereNull('deleted_at')->orderBy('id')->get() as $account) {
            $sum = fn ($type) => (float) DB::table('transactions')->where('account_id', $account->id)->whereNull('deleted_at')
                ->whereIn('type', [$type, $type . '-transfer'])->sum('amount');
            $balance = $account->opening_balance + $sum('income') - $sum('expense');

            $rows[$account->id] = ['name' => $account->name, 'text' => number_format($balance, fmod($balance, 1.0) == 0.0 ? 0 : 2) . ' ' . $account->currency_code];
        }

        return $rows;
    }

    protected function multiply(array $columns, float $factor): array
    {
        return array_combine($columns, array_map(fn ($column) => DB::raw($column . ' * ' . $this->number($factor)), $columns)) ?: [];
    }

    /** Plain decimal notation for SQL. */
    protected function number(float $value): string
    {
        return rtrim(rtrim(sprintf('%.12F', $value), '0'), '.');
    }

    protected function setting(): string
    {
        return (string) (DB::table('settings')->where('company_id', $this->company)->where('key', 'default.currency')->value('value')
            ?: config('setting.fallback.default.currency'));
    }
}
