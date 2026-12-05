<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->timestamp('access_expires_at')->nullable()->after('client_organization_id');
            $table->boolean('allow_pdf_download')->default(false)->after('access_expires_at');
        });

        Schema::create('staff_client_assignments', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->foreignId('client_organization_id')->constrained('client_organizations')->cascadeOnDelete();
            $table->timestamps();

            $table->unique(['user_id', 'client_organization_id'], 'staff_client_unique');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('staff_client_assignments');

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['access_expires_at', 'allow_pdf_download']);
        });
    }
};
