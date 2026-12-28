<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Seller accounts shown on the customer invoice page: the account/Sheba for a bank transfer and the
     * holder's name and national ID for a cheque (the payee registered in Sayad).
     */
    public function up(): void
    {
        Schema::table('cheque_bank_details', function (Blueprint $table) {
            if (! Schema::hasColumn('cheque_bank_details', 'holder_national_id')) {
                $table->string('holder_national_id', 10)->nullable();
            }

            if (! Schema::hasColumn('cheque_bank_details', 'show_on_invoice')) {
                $table->boolean('show_on_invoice')->default(false);
            }
        });
    }

    public function down(): void
    {
        Schema::table('cheque_bank_details', function (Blueprint $table) {
            if (Schema::hasColumn('cheque_bank_details', 'show_on_invoice')) {
                $table->dropColumn('show_on_invoice');
            }

            if (Schema::hasColumn('cheque_bank_details', 'holder_national_id')) {
                $table->dropColumn('holder_national_id');
            }
        });
    }
};
