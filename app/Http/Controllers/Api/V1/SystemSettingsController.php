<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SystemSettingsController extends Controller
{
    /**
     * Retrieve all application system settings.
     */
    public function index(Request $request): JsonResponse
    {
        $this->authorizePermission('settings.view');

        $settings = DB::table('system_settings')
            ->select('key', 'value', 'group', 'updated_at')
            ->get()
            ->keyBy('key')
            ->map(fn ($item) => $item->value);

        return response()->json([
            'data' => $settings,
            'status' => 200,
        ], 200);
    }

    /**
     * Update application system settings.
     */
    public function update(Request $request): JsonResponse
    {
        $this->authorizePermission('settings.update');

        $validated = $request->validate([
            'app_name' => ['nullable', 'string', 'max:255'],
            'timezone' => ['nullable', 'string', 'max:100'],
            'date_format' => ['nullable', 'string', 'max:50'],
            'time_format' => ['nullable', 'string', 'in:12-hour,24-hour'],
            'default_locale' => ['nullable', 'string', 'in:en,es,fr,de'],
            'maintenance_mode' => ['nullable', 'boolean'],
        ]);

        $now = now();
        $updatedKeys = [];

        foreach ($validated as $key => $value) {
            if (!is_null($value)) {
                $valStr = is_bool($value) ? ($value ? '1' : '0') : (string) $value;
                DB::table('system_settings')->updateOrInsert(
                    ['key' => $key],
                    [
                        'value' => $valStr,
                        'group' => 'general',
                        'updated_at' => $now,
                    ]
                );
                $updatedKeys[] = $key;
            }
        }

        AuditLogService::log('settings.update', null, [
            'updated_settings' => $updatedKeys,
        ], $request->user()?->id, $request);

        $settings = DB::table('system_settings')
            ->select('key', 'value')
            ->get()
            ->keyBy('key')
            ->map(fn ($item) => $item->value);

        return response()->json([
            'message' => 'System settings updated successfully.',
            'data' => $settings,
            'status' => 200,
        ], 200);
    }
}
