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
    public function up()
    {
        // B-01..B-04: extra bank/cash box details, kept outside the core accounts table
        if (! Schema::hasTable('cheque_bank_details')) {
            Schema::create('cheque_bank_details', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id');
                $table->unsignedInteger('account_id');
                $table->string('kind')->default('bank'); // bank | cash
                $table->string('account_type')->nullable(); // current | savings | deposit | other
                $table->string('branch_name')->nullable();
                $table->string('branch_code')->nullable();
                $table->string('iban')->nullable();
                $table->string('card_number')->nullable();
                $table->date('opened_at')->nullable();
                $table->string('holder_name')->nullable();
                $table->double('blocked_amount', 15, 4)->default('0.0000');
                $table->string('print_template')->nullable();
                $table->string('created_from', 100)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'account_id'], 'chq_bank_details_company_account');
            });
        }

        // A-01: intermediate accounts per role and currency
        if (! Schema::hasTable('cheque_intermediate_accounts')) {
            Schema::create('cheque_intermediate_accounts', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id');
                $table->string('role'); // receivable | in_collection | protested | payable
                $table->string('currency_code');
                $table->unsignedInteger('account_id');
                $table->string('created_from', 100)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'role', 'currency_code'], 'chq_intermediate_company_role_currency');
            });
        }

        // K-01..K-03
        if (! Schema::hasTable('cheque_books')) {
            Schema::create('cheque_books', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id');
                $table->unsignedInteger('account_id');
                $table->string('serial_start');
                $table->unsignedInteger('leaves_count');
                $table->date('received_at');
                $table->text('description')->nullable();
                $table->string('created_from', 100)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'account_id'], 'chq_books_company_account');
            });
        }

        if (! Schema::hasTable('cheque_leaves')) {
            Schema::create('cheque_leaves', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id');
                $table->unsignedBigInteger('book_id');
                $table->string('serial_number');
                $table->string('sayad_id', 16)->nullable();
                $table->string('status')->default('unused'); // unused | used | void
                $table->unsignedBigInteger('cheque_id')->nullable();
                $table->string('created_from', 100)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'book_id', 'status'], 'chq_leaves_company_book_status');
            });
        }

        // R / P: receipt and payment vouchers
        if (! Schema::hasTable('cheque_vouchers')) {
            Schema::create('cheque_vouchers', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id');
                $table->string('type'); // receipt | payment
                $table->string('kind')->nullable(); // from_customer, to_vendor, other ...
                $table->string('number');
                $table->unsignedInteger('contact_id');
                $table->date('paid_at');
                $table->unsignedInteger('account_id'); // cash box (receipt) or cash source (payment)
                $table->string('currency_code');
                $table->double('currency_rate', 15, 8)->default(1);
                $table->double('cash_amount', 15, 4)->default('0.0000');
                $table->double('transfer_amount', 15, 4)->default('0.0000');
                $table->unsignedInteger('transfer_account_id')->nullable();
                $table->string('transfer_reference')->nullable();
                $table->double('discount', 15, 4)->default('0.0000');
                $table->double('total', 15, 4)->default('0.0000');
                $table->text('description')->nullable();
                $table->string('created_from', 100)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'type'], 'chq_vouchers_company_type');
            });
        }

        if (! Schema::hasTable('cheque_voucher_documents')) {
            Schema::create('cheque_voucher_documents', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id');
                $table->unsignedBigInteger('voucher_id');
                $table->unsignedInteger('document_id');
                $table->double('amount', 15, 4);
                $table->string('created_from', 100)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'voucher_id'], 'chq_voucher_docs_company_voucher');
            });
        }

        // R-06: every core transaction a voucher produced
        if (! Schema::hasTable('cheque_voucher_transactions')) {
            Schema::create('cheque_voucher_transactions', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id');
                $table->unsignedBigInteger('voucher_id');
                $table->unsignedInteger('transaction_id');
                $table->string('method'); // cash | transfer | cheque | spent_cheque | discount
                $table->unsignedBigInteger('cheque_id')->nullable();
                $table->unsignedInteger('document_id')->nullable();
                $table->string('created_from', 100)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'voucher_id'], 'chq_voucher_trx_company_voucher');
                $table->index(['company_id', 'cheque_id'], 'chq_voucher_trx_company_cheque');
            });
        }

        if (! Schema::hasTable('cheques')) {
            Schema::create('cheques', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id');
                $table->string('direction'); // received | issued
                $table->string('status');
                $table->string('number'); // serial / پشت نمره
                $table->string('sayad_id', 16)->nullable();
                $table->double('amount', 15, 4);
                $table->string('currency_code');
                $table->double('currency_rate', 15, 8)->default(1);
                $table->date('due_at');
                $table->string('bank_name')->nullable();
                $table->string('branch_code')->nullable();
                $table->string('branch_name')->nullable();
                $table->string('bank_account_number')->nullable();
                $table->string('owner_name')->nullable(); // صاحب چک
                $table->unsignedInteger('contact_id'); // طرف مقابل
                $table->unsignedInteger('holder_contact_id')->nullable(); // spent to
                $table->unsignedInteger('location_account_id')->nullable(); // cash box / bank
                $table->unsignedBigInteger('leaf_id')->nullable();
                $table->unsignedBigInteger('voucher_id')->nullable();
                $table->boolean('sayad_registered')->default(0);
                $table->boolean('sayad_confirmed')->default(0);
                $table->text('description')->nullable();
                $table->string('created_from', 100)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'direction', 'status'], 'chq_cheques_company_direction_status');
                $table->index(['company_id', 'due_at'], 'chq_cheques_company_due');
                $table->index(['company_id', 'sayad_id'], 'chq_cheques_company_sayad');
            });
        }

        // C-09: history
        if (! Schema::hasTable('cheque_operations')) {
            Schema::create('cheque_operations', function (Blueprint $table) {
                $table->id();
                $table->unsignedInteger('company_id');
                $table->unsignedBigInteger('cheque_id');
                $table->string('type');
                $table->string('number');
                $table->string('from_status')->nullable();
                $table->string('to_status');
                $table->date('operated_at');
                $table->unsignedInteger('account_id')->nullable();
                $table->unsignedInteger('contact_id')->nullable();
                $table->unsignedBigInteger('voucher_id')->nullable();
                $table->unsignedInteger('transfer_id')->nullable();
                $table->text('description')->nullable();
                $table->string('created_from', 100)->nullable();
                $table->unsignedInteger('created_by')->nullable();
                $table->timestamps();
                $table->softDeletes();

                $table->index(['company_id', 'cheque_id'], 'chq_operations_company_cheque');
            });
        }
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down()
    {
        Schema::dropIfExists('cheque_operations');
        Schema::dropIfExists('cheques');
        Schema::dropIfExists('cheque_voucher_transactions');
        Schema::dropIfExists('cheque_voucher_documents');
        Schema::dropIfExists('cheque_vouchers');
        Schema::dropIfExists('cheque_leaves');
        Schema::dropIfExists('cheque_books');
        Schema::dropIfExists('cheque_intermediate_accounts');
        Schema::dropIfExists('cheque_bank_details');
    }
};
