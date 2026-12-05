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
        Schema::table('client_organizations', function (Blueprint $table) {
            $table->longText('logo')->nullable()->after('address');
            $table->string('industry', 100)->nullable()->after('logo');
            $table->json('standards')->nullable()->after('industry');
            $table->string('doc_prefix', 50)->nullable()->after('standards');
            $table->string('default_issue_no', 20)->default('01')->after('doc_prefix');
            $table->string('default_rev_no', 20)->default('00')->after('default_issue_no');
            $table->string('prepared_by_title', 100)->nullable()->after('default_rev_no');
            $table->string('incharge_title', 100)->nullable()->after('prepared_by_title');
            $table->string('approved_by_title', 100)->nullable()->after('incharge_title');
            $table->string('director_title', 100)->nullable()->after('approved_by_title');
            $table->string('payment_status', 30)->default('pending')->after('director_title');
            $table->date('renewal_date')->nullable()->after('payment_status');
            $table->string('lapse_behavior', 30)->default('read_only')->after('renewal_date');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::table('client_organizations', function (Blueprint $table) {
            $table->dropColumn([
                'logo',
                'industry',
                'standards',
                'doc_prefix',
                'default_issue_no',
                'default_rev_no',
                'prepared_by_title',
                'incharge_title',
                'approved_by_title',
                'director_title',
                'payment_status',
                'renewal_date',
                'lapse_behavior',
            ]);
        });
    }
};
