<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('invoice_number_reservations')) {
            return;
        }

        Schema::create('invoice_number_reservations', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('company_id');
            $table->string('type', 30);
            $table->string('number', 191);
            $table->unsignedInteger('document_id')->nullable();
            $table->timestamps();

            // The guarantee: one use of a number per company and document type, ever. The documents
            // table's own unique index includes the nullable deleted_at, which never collides on NULL.
            $table->unique(['company_id', 'type', 'number']);
        });
    }

    public function down(): void
    {
        // Intentionally empty: dropping the table would allow numbers to be issued twice.
    }
};
