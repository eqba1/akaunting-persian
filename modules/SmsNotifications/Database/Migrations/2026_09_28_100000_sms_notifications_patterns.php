<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * A message sent through an IPPanel pattern keeps the pattern code and its variable values, so the
     * queued send (and a manual retry) uses exactly what was rendered when the event happened.
     */
    public function up(): void
    {
        Schema::table('sms_notification_messages', function (Blueprint $table) {
            if (! Schema::hasColumn('sms_notification_messages', 'pattern_code')) {
                $table->string('pattern_code', 64)->nullable();
            }

            if (! Schema::hasColumn('sms_notification_messages', 'pattern_values')) {
                $table->text('pattern_values')->nullable();
            }
        });
    }

    public function down(): void
    {
        Schema::table('sms_notification_messages', function (Blueprint $table) {
            foreach (['pattern_values', 'pattern_code'] as $column) {
                if (Schema::hasColumn('sms_notification_messages', $column)) {
                    $table->dropColumn($column);
                }
            }
        });
    }
};
