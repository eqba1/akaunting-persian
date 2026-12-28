<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        // Payment options the admin allowed on an invoice (JSON list). NULL means "not decided yet":
        // a draft invoice cannot be sent until the admin decides, an empty list is a valid decision.
        if (! Schema::hasColumn('documents', 'payment_options')) {
            Schema::table('documents', function (Blueprint $table) {
                $table->text('payment_options')->nullable();
            });
        }

        // A customer's declaration that they paid by cash, cheque or bank transfer. Text details only;
        // it never touches the ledger until an admin approves it.
        if (! Schema::hasTable('document_payment_requests')) {
            Schema::create('document_payment_requests', function (Blueprint $table) {
                $table->increments('id');
                $table->uuid('uuid')->unique();
                $table->unsignedInteger('company_id');
                $table->unsignedInteger('document_id');
                $table->unsignedInteger('contact_id')->nullable();
                $table->string('option', 20);
                $table->string('payment_method', 100);
                $table->string('status', 20);
                $table->decimal('amount', 15, 4);
                $table->string('currency_code', 3);
                $table->text('details');
                $table->string('origin', 10);
                $table->unsignedInteger('transaction_id')->nullable();
                $table->unsignedInteger('voucher_id')->nullable();
                $table->unsignedInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('review_note', 500)->nullable();
                $table->string('created_from', 100)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();

                // Named: the generated name passes MySQL's 64 characters with the installer's table prefix.
                $table->index(['company_id', 'document_id', 'status'], 'payment_requests_document_status_index');
                $table->index(['company_id', 'status']);
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        Schema::dropIfExists('document_payment_requests');

        if (Schema::hasColumn('documents', 'payment_options')) {
            Schema::table('documents', function (Blueprint $table) {
                $table->dropColumn('payment_options');
            });
        }
    }
};
