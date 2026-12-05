<?php

use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\AuditLogController;
use App\Http\Controllers\Api\V1\CatalogItemController;
use App\Http\Controllers\Api\V1\ClientOrganizationController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\PermissionController;
use App\Http\Controllers\Api\V1\RoleController;
use App\Http\Controllers\Api\V1\SystemSettingsController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes — QualityShift
| All endpoints versioned under /api/v1
|--------------------------------------------------------------------------
*/

Route::prefix('v1')->group(function () {
    // Public authentication endpoints
    Route::prefix('auth')->group(function () {
        Route::post('/login', [AuthController::class, 'login']);
        Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
        Route::post('/reset-password', [AuthController::class, 'resetPassword']);

        // Authenticated session endpoints
        Route::middleware(['auth:sanctum', 'active'])->group(function () {
            Route::post('/logout', [AuthController::class, 'logout']);
            Route::get('/me', [AuthController::class, 'me']);
            Route::put('/profile', [AuthController::class, 'updateProfile']);
            Route::get('/permissions', [AuthController::class, 'permissions']);
            Route::put('/password', [AuthController::class, 'updatePassword']);
            Route::put('/notifications', [AuthController::class, 'updateNotificationPreferences']);
        });
    });

    // Protected application endpoints
    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        // Dashboard
        Route::get('/dashboard/summary', [DashboardController::class, 'summary']);

        // User Administration
        Route::get('/users', [UserController::class, 'index']);
        Route::post('/users', [UserController::class, 'store']);
        Route::get('/users/{user}', [UserController::class, 'show']);
        Route::put('/users/{user}', [UserController::class, 'update']);
        Route::put('/users/{user}/status', [UserController::class, 'updateStatus']);
        Route::put('/users/{user}/roles', [UserController::class, 'assignRoles']);
        Route::delete('/users/{user}', [UserController::class, 'destroy']);

        // Role Administration
        Route::get('/roles', [RoleController::class, 'index']);
        Route::post('/roles', [RoleController::class, 'store']);
        Route::get('/roles/{role}', [RoleController::class, 'show']);
        Route::put('/roles/{role}', [RoleController::class, 'update']);
        Route::delete('/roles/{role}', [RoleController::class, 'destroy']);
        Route::put('/roles/{role}/permissions', [RoleController::class, 'syncPermissions']);

        // Permission Administration
        Route::get('/permissions', [PermissionController::class, 'index']);
        Route::get('/permissions/grouped', [PermissionController::class, 'grouped']);

        // Client Organizations
        Route::get('/clients', [ClientOrganizationController::class, 'index']);
        Route::get('/clients/check-code', [ClientOrganizationController::class, 'checkCode']);
        Route::post('/clients', [ClientOrganizationController::class, 'store']);
        Route::get('/clients/{client}', [ClientOrganizationController::class, 'show']);
        Route::put('/clients/{client}', [ClientOrganizationController::class, 'update']);
        Route::put('/clients/{client}/status', [ClientOrganizationController::class, 'updateStatus']);

        // Audit Logs
        Route::get('/audit-logs', [AuditLogController::class, 'index']);
        Route::get('/audit-logs/export', [AuditLogController::class, 'export']);

        // System Settings
        Route::get('/settings', [SystemSettingsController::class, 'index']);
        Route::put('/settings', [SystemSettingsController::class, 'update']);

        // Master Catalogs (Industries, Standards, Departments)
        Route::get('/catalogs', [CatalogItemController::class, 'index']);
        Route::post('/catalogs', [CatalogItemController::class, 'store']);
        Route::put('/catalogs/{catalog}', [CatalogItemController::class, 'update']);
        Route::delete('/catalogs/{catalog}', [CatalogItemController::class, 'destroy']);
    });
});
