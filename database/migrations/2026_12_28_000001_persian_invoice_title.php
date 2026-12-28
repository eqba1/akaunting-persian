<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Persian companies were created with the English default invoice title. A title someone typed is kept. */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('settings')) {
            return;
        }

        $companies = DB::table('settings')->where('key', 'default.locale')->where('value', 'fa-IR')->pluck('company_id');

        DB::table('settings')->whereIn('company_id', $companies)->where('key', 'invoice.title')->where('value', 'Invoice')
            ->update(['value' => 'فاکتور']);
    }

    public function down(): void
    {
    }
};
