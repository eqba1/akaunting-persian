<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('sms_notification_messages')) {
            return;
        }

        Schema::create('sms_notification_messages', function (Blueprint $table) {
            // The id is also the localid sent to the provider, which refuses to send one twice.
            $table->increments('id');
            $table->unsignedInteger('company_id');
            $table->string('event', 30);
            // One message per business event (invoice sent, payment recorded); null for test messages.
            $table->string('dedupe_key', 80)->nullable();
            $table->unsignedInteger('document_id')->nullable();
            $table->unsignedInteger('transaction_id')->nullable();
            $table->unsignedInteger('contact_id')->nullable();
            $table->string('provider', 30);
            $table->string('receptor', 20)->nullable();
            $table->text('message');
            $table->string('status', 20);
            $table->string('skip_reason', 40)->nullable();
            $table->string('provider_message_id', 40)->nullable();
            $table->integer('provider_status')->nullable();
            $table->integer('last_code')->nullable();
            $table->string('last_error', 60)->nullable();
            $table->unsignedInteger('cost')->nullable();
            $table->unsignedInteger('attempts')->default(0);
            $table->timestamp('last_attempt_at')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamp('delivered_at')->nullable();
            $table->timestamp('checked_at')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();

            $table->unique(['company_id', 'dedupe_key']);
            $table->index(['company_id', 'status']);
            $table->index(['company_id', 'document_id']);
        });
    }

    public function down(): void
    {
        // Intentionally empty: the outbox is the record of what was sent to customers.
    }
};
