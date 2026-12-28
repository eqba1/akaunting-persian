<?php

use App\Traits\Permissions;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    use Permissions;

    /**
     * Permissions granting access to the postal label screens and their settings.
     */
    protected array $permissions = [
        'sales-postal-labels' => 'c,r,u,d',
        'settings-postal-label' => 'r,u',
    ];

    /**
     * Run the migrations.
     *
     * @return void
     */
    public function up(): void
    {
        Schema::create('postal_labels', function (Blueprint $table) {
            $table->increments('id');
            $table->integer('company_id');
            $table->integer('contact_id')->nullable();
            $table->integer('document_id')->nullable();

            // Empty means the default template from the settings.
            $table->string('template')->nullable();
            $table->string('reference')->nullable();

            // Sender and receiver are copied when the label is made, so a printed label never changes afterwards.
            $table->string('sender_name')->nullable();
            $table->string('sender_phone')->nullable();
            $table->text('sender_address')->nullable();
            $table->string('sender_city')->nullable();
            $table->string('sender_state')->nullable();
            $table->string('sender_zip_code')->nullable();

            $table->string('receiver_name');
            $table->string('receiver_phone')->nullable();
            $table->text('receiver_address')->nullable();
            $table->string('receiver_city')->nullable();
            $table->string('receiver_state')->nullable();
            $table->string('receiver_zip_code')->nullable();

            $table->text('notes')->nullable();
            $table->string('created_from')->nullable();
            $table->integer('created_by')->nullable();
            $table->timestamps();
            $table->softDeletes();

            $table->index('company_id');
            $table->index('contact_id');
            $table->index('document_id');
        });

        $this->attachPermissionsToAdminRoles($this->permissions);

        // Accountants can read and print labels, as they can read invoices.
        $this->applyPermissionsToRoles(role_model_class()::where('name', 'accountant')->get(), 'attach', ['sales-postal-labels' => 'r']);
    }

    /**
     * Reverse the migrations.
     *
     * @return void
     */
    public function down(): void
    {
        $this->detachPermissionsFromAdminRoles($this->permissions);
        $this->applyPermissionsToRoles(role_model_class()::where('name', 'accountant')->get(), 'detach', ['sales-postal-labels' => 'r']);

        Schema::dropIfExists('postal_labels');
    }
};
