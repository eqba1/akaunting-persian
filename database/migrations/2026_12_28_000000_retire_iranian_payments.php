<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The online payment gateway module (Zarinpal) was removed from the code. Its rows in the modules
 * table are switched off so no company lists it as enabled.
 *
 * Financial evidence stays: transactions, iranian_payment_attempts and its logs are not touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }

        $companies = DB::table('modules')->where('alias', 'iranian-payments')->pluck('company_id')->unique();

        DB::table('modules')->where('alias', 'iranian-payments')->where('enabled', 1)
            ->update(['enabled' => 0, 'updated_at' => now()]);

        foreach ($companies as $company_id) {
            foreach (['admin', 'customer', 'all'] as $audience) {
                Cache::forget('payment_methods.' . $company_id . '.' . $audience);
            }

            Cache::forget('apps.installed.' . $company_id);
        }

        Cache::forget(config('module.cache.key') . '.statuses');
    }

    public function down(): void
    {
        // The module no longer exists, so there is nothing to switch back on.
    }
};
