<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bank_transfer_accounts')) {
            Schema::create('bank_transfer_accounts', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('company_id');
                $table->string('holder_name', 100);
                $table->string('bank_name', 100);
                $table->string('card_number', 16)->nullable();
                $table->string('account_number', 40)->nullable();
                $table->string('sheba', 26)->nullable();
                $table->unsignedInteger('ledger_account_id');
                $table->boolean('enabled')->default(true);
                $table->unsignedInteger('sort')->default(0);
                $table->string('created_from', 100)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'enabled']);
            });
        }

        if (! Schema::hasTable('bank_transfer_submissions')) {
            Schema::create('bank_transfer_submissions', function (Blueprint $table) {
                $table->increments('id');
                $table->uuid('uuid')->unique();
                $table->unsignedInteger('company_id');
                $table->unsignedInteger('document_id');
                $table->unsignedInteger('contact_id')->nullable();
                $table->unsignedInteger('bank_account_id');
                // What the customer saw when paying; account edits never rewrite history.
                $table->text('account_snapshot');
                $table->string('origin', 10);
                $table->string('status', 20);
                $table->decimal('amount', 15, 4);
                $table->string('currency_code', 3);
                $table->date('paid_at');
                $table->string('payer_name', 100);
                $table->string('reference', 64)->nullable();
                $table->string('payer_card_last4', 4)->nullable();
                $table->string('receipt_path', 191)->nullable();
                $table->string('receipt_mime', 50)->nullable();
                $table->unsignedInteger('receipt_size')->nullable();
                $table->unsignedInteger('transaction_id')->nullable();
                $table->unsignedInteger('reviewed_by')->nullable();
                $table->timestamp('reviewed_at')->nullable();
                $table->string('review_note', 500)->nullable();
                $table->string('created_from', 100)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();

                $table->index(['company_id', 'status']);
                $table->index(['company_id', 'document_id']);
                // One ledger entry can only ever come from one approved submission.
                $table->unique('transaction_id');
            });
        }

        if (! Schema::hasTable('bank_transfer_events')) {
            Schema::create('bank_transfer_events', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('company_id');
                $table->unsignedInteger('submission_id');
                $table->string('event', 30);
                $table->unsignedInteger('user_id')->nullable();
                $table->string('note', 500)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['company_id', 'submission_id']);
            });
        }
    }

    public function down(): void
    {
        // Submissions, receipts and review history are financial evidence and are never dropped
        // by a rollback. Remove manually after exporting if the module is retired for good.
    }
};
