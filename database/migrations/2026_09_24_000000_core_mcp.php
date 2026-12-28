<?php

use App\Traits\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use Permissions;

    /**
     * Settings > MCP and its request log.
     */
    protected array $permissions = [
        'settings-mcp' => 'r,u',
        'settings-mcp-requests' => 'r',
    ];

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        // What a key may do over MCP: null (not allowed), "read" or "write".
        // Existing keys stay off until someone chooses, so turning MCP on grants nothing by itself.
        Schema::table('api_keys', function (Blueprint $table) {
            $table->string('mcp_scope', 16)->nullable()->after('enabled');
        });

        // One row per JSON-RPC message received on /mcp, including refused ones.
        Schema::create('mcp_requests', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->integer('company_id')->nullable();
            $table->integer('api_key_id')->nullable();
            $table->integer('user_id')->nullable();
            $table->string('session_id', 64)->nullable();
            $table->string('client_name')->nullable();
            $table->string('client_version', 64)->nullable();
            $table->string('method', 64)->nullable();
            $table->string('tool', 64)->nullable();
            $table->text('arguments')->nullable();

            // success | rejected | error
            $table->string('status', 16);
            $table->string('reason', 32)->nullable();
            $table->unsignedSmallInteger('http_status')->nullable();
            $table->text('message')->nullable();
            $table->text('response')->nullable();

            // What the call touched, e.g. the invoice it created.
            $table->string('subject_type')->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();

            $table->unsignedInteger('duration_ms')->nullable();
            $table->string('ip', 45)->nullable();
            $table->string('user_agent')->nullable();
            $table->string('created_from')->nullable();
            $table->integer('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['company_id', 'created_at']);
            $table->index(['company_id', 'status']);
            $table->index('api_key_id');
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

        Schema::dropIfExists('mcp_requests');

        Schema::table('api_keys', function (Blueprint $table) {
            $table->dropColumn('mcp_scope');
        });
    }
};
