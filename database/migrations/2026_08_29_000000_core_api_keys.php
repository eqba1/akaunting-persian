<?php

use App\Traits\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use Permissions;

    /**
     * Permissions granting access to the API key screens.
     */
    protected array $permissions = [
        'settings-api-keys' => 'c,r,u,d',
    ];

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('api_keys', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('company_id');
            $table->integer('user_id');
            $table->string('name');

            // Plaintext lookup handle (ak_<company>_<6 chars>). Indexed so a
            // request finds its key without scanning, and safe to display.
            $table->string('prefix', 32);

            // SHA-256 of the secret. The secret itself is never stored.
            $table->string('token', 64);

            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->boolean('enabled')->default(1);
            $table->string('created_from')->nullable();
            $table->integer('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->unique('token');
            $table->index('prefix');
            $table->index(['company_id', 'enabled']);
            $table->index('user_id');
        });

        $this->attachPermissionsToAdminRoles($this->permissions);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        $this->detachPermissionsFromAdminRoles($this->permissions);

        Schema::dropIfExists('api_keys');
    }
};
