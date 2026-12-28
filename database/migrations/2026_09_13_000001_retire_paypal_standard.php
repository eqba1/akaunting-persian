<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Withdraws PayPal from operation in every company that still has it enabled.
 *
 * Nothing is deleted: the module row, its settings and every historical PayPal
 * transaction stay. Each change is recorded in module_histories with a marker, so
 * down() re-enables exactly the rows this migration disabled and nothing else.
 */
return new class extends Migration
{
    public const MARKER = 'retired by migration 2026_09_13_000001_retire_paypal_standard';

    public function up(): void
    {
        if (! Schema::hasTable('modules') || ! Schema::hasTable('module_histories')) {
            return;
        }

        $now = now();

        $rows = DB::table('modules')
            ->where('alias', 'paypal-standard')
            ->where('enabled', 1)
            ->whereNull('deleted_at')
            ->get(['id', 'company_id']);

        foreach ($rows as $row) {
            DB::table('modules')->where('id', $row->id)->update(['enabled' => 0, 'updated_at' => $now]);

            DB::table('module_histories')->insert($this->history($row, $now));

            $this->forgetCaches($row->company_id);
        }

        Cache::forget(config('module.cache.key') . '.statuses');
    }

    public function down(): void
    {
        if (! Schema::hasTable('module_histories')) {
            return;
        }

        $histories = DB::table('module_histories')
            ->where('description', self::MARKER)
            ->whereNull('deleted_at')
            ->get(['id', 'module_id', 'company_id']);

        foreach ($histories as $history) {
            DB::table('modules')->where('id', $history->module_id)->where('alias', 'paypal-standard')->update(['enabled' => 1, 'updated_at' => now()]);
            DB::table('module_histories')->where('id', $history->id)->delete();

            $this->forgetCaches($history->company_id);
        }

        Cache::forget(config('module.cache.key') . '.statuses');
    }

    protected function history(object $row, $now): array
    {
        $history = [
            'company_id' => $row->company_id,
            'module_id' => $row->id,
            'version' => '3.0.3',
            'description' => self::MARKER,
            'created_at' => $now,
            'updated_at' => $now,
        ];

        // Older schemas carried a mandatory category column.
        if (Schema::hasColumn('module_histories', 'category')) {
            $history['category'] = 'payment-method';
        }

        if (Schema::hasColumn('module_histories', 'created_from')) {
            $history['created_from'] = 'core::migration';
        }

        return $history;
    }

    protected function forgetCaches(int $company_id): void
    {
        foreach (['admin', 'customer', 'all'] as $audience) {
            Cache::forget('payment_methods.' . $company_id . '.' . $audience);
        }
    }
};
