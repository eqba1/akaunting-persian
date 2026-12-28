<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The customer pastes the text of their bank receipt; there is no image upload any more. */
    public function up(): void
    {
        if (! Schema::hasColumn('bank_transfer_submissions', 'receipt_text')) {
            Schema::table('bank_transfer_submissions', function (Blueprint $table) {
                $table->text('receipt_text')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('bank_transfer_submissions', 'receipt_text')) {
            Schema::table('bank_transfer_submissions', function (Blueprint $table) {
                $table->dropColumn('receipt_text');
            });
        }
    }
};
