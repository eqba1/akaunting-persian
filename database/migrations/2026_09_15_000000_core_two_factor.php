<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Two-factor authentication (TOTP, RFC 6238) belongs to a user, not a company.
 *
 *  - user_two_factor: encrypted secret, pending setup, last accepted time step (replay guard) and
 *    the moment after which older sessions are no longer valid;
 *  - user_two_factor_recovery_codes: one-way hashed, single-use codes;
 *  - user_security_events: audit trail (never holds secrets or codes).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('user_two_factor')) {
            Schema::create('user_two_factor', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id')->unique();
                $table->text('secret')->nullable();
                $table->timestamp('confirmed_at')->nullable();
                $table->text('pending_secret')->nullable();
                // Unix seconds, not timestamps: Akaunting switches PHP's timezone per company part-way through a
                // request, so a local time written in one request can be read as another timezone in the next.
                $table->unsignedBigInteger('pending_created_at')->nullable();
                $table->unsignedBigInteger('last_used_step')->nullable();
                $table->unsignedBigInteger('sessions_revoked_at')->nullable();
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('user_two_factor_recovery_codes')) {
            Schema::create('user_two_factor_recovery_codes', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->string('code_hash');
                $table->timestamp('used_at')->nullable();
                $table->timestamps();

                $table->index(['user_id', 'used_at']);
            });
        }

        if (! Schema::hasTable('user_security_events')) {
            Schema::create('user_security_events', function (Blueprint $table) {
                $table->increments('id');
                $table->unsignedInteger('user_id');
                $table->string('event', 40);
                $table->string('actor', 20);
                $table->string('detail', 191)->nullable();
                $table->string('ip', 45)->nullable();
                $table->string('user_agent', 191)->nullable();
                $table->timestamp('created_at')->nullable();

                $table->index(['user_id', 'created_at']);
            });
        }
    }

    public function down(): void
    {
        // Rolling back removes two-factor protection from every account; the audit trail is kept.
        Schema::dropIfExists('user_two_factor_recovery_codes');
        Schema::dropIfExists('user_two_factor');
    }
};
