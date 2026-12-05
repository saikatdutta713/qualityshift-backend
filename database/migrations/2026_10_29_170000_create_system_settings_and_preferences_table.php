<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        // 1. Add notification_preferences column to users if not present
        if (!Schema::hasColumn('users', 'notification_preferences')) {
            Schema::table('users', function (Blueprint $table) {
                $table->json('notification_preferences')->nullable()->after('client_organization_id');
            });
        }

        // 2. Create system_settings table
        if (!Schema::hasTable('system_settings')) {
            Schema::create('system_settings', function (Blueprint $table) {
                $table->id();
                $table->string('key')->unique();
                $table->text('value')->nullable();
                $table->string('group')->default('general');
                $table->timestamps();
            });

            // Seed default settings
            $now = now();
            DB::table('system_settings')->insert([
                [
                    'key' => 'app_name',
                    'value' => 'QualityShift Portal',
                    'group' => 'general',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'key' => 'timezone',
                    'value' => 'UTC',
                    'group' => 'general',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'key' => 'date_format',
                    'value' => 'YYYY-MM-DD',
                    'group' => 'general',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'key' => 'time_format',
                    'value' => '12-hour',
                    'group' => 'general',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'key' => 'default_locale',
                    'value' => 'en',
                    'group' => 'general',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
                [
                    'key' => 'maintenance_mode',
                    'value' => '0',
                    'group' => 'general',
                    'created_at' => $now,
                    'updated_at' => $now,
                ],
            ]);
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('system_settings');

        if (Schema::hasColumn('users', 'notification_preferences')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('notification_preferences');
            });
        }
    }
};
