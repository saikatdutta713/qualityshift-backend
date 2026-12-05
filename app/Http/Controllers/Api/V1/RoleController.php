<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Roles\CreateRoleRequest;
use App\Http\Requests\Roles\SyncRolePermissionsRequest;
use App\Http\Requests\Roles\UpdateRoleRequest;
use App\Http\Resources\RoleResource;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleController extends Controller
{
    protected const SYSTEM_ROLES = ['Owner', 'Staff', 'Client', 'Auditor'];

    /**
     * Display a listing of roles.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizePermission('roles.view');

        $roles = Role::with(['permissions'])
            ->withCount(['users', 'permissions'])
            ->get();

        return RoleResource::collection($roles);
    }

    /**
     * Store a newly created role.
     */
    public function store(CreateRoleRequest $request): JsonResponse
    {
        $role = Role::create([
            'name' => $request->validated('name'),
            'guard_name' => 'web',
        ]);

        if ($permissions = $request->input('permissions')) {
            $role->syncPermissions($permissions);
        }

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        AuditLogService::log('role.create', $role, [
            'name' => $role->name,
            'permissions' => $permissions ?? [],
        ], Auth::id(), $request);

        return response()->json([
            'message' => 'Role created successfully.',
            'data' => new RoleResource($role->load(['permissions'])),
            'status' => 201,
        ], 201);
    }

    /**
     * Display the specified role.
     */
    public function show(Role $role): JsonResponse
    {
        $this->authorizePermission('roles.view');

        return response()->json([
            'data' => new RoleResource($role->load(['permissions'])->loadCount(['users'])),
            'status' => 200,
        ], 200);
    }

    /**
     * Update the specified role.
     */
    public function update(UpdateRoleRequest $request, Role $role): JsonResponse
    {
        if (in_array($role->name, self::SYSTEM_ROLES, true)) {
            return response()->json([
                'message' => 'System roles cannot be renamed.',
                'status' => 422,
            ], 422);
        }

        $oldName = $role->name;
        $role->update(['name' => $request->validated('name')]);

        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        AuditLogService::log('role.update', $role, [
            'old_name' => $oldName,
            'new_name' => $role->name,
        ], Auth::id(), $request);

        return response()->json([
            'message' => 'Role updated successfully.',
            'data' => new RoleResource($role->load(['permissions'])),
            'status' => 200,
        ], 200);
    }

    /**
     * Delete the specified role.
     */
    public function destroy(Request $request, Role $role): JsonResponse
    {
        $this->authorizePermission('roles.delete');

        if (in_array($role->name, self::SYSTEM_ROLES, true)) {
            return response()->json([
                'message' => 'Default system roles cannot be deleted.',
                'status' => 422,
            ], 422);
        }

        AuditLogService::log('role.delete', $role, [
            'deleted_role' => $role->name,
        ], Auth::id(), $request);

        $role->delete();
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        return response()->json([
            'message' => 'Role deleted successfully.',
            'status' => 200,
        ], 200);
    }

    /**
     * Synchronize permissions for a role.
     */
    public function syncPermissions(SyncRolePermissionsRequest $request, Role $role): JsonResponse
    {
        $permissions = $request->validated('permissions');

        // Protect Owner role against stripping critical administration permissions
        if ($role->name === 'Owner') {
            $requiredOwnerPerms = ['roles.manage', 'permissions.manage', 'users.assign-roles'];
            foreach ($requiredOwnerPerms as $required) {
                if (! in_array($required, $permissions, true)) {
                    return response()->json([
                        'message' => "The Owner role cannot be stripped of critical permission: {$required}.",
                        'status' => 422,
                    ], 422);
                }
            }
        }

        $role->syncPermissions($permissions);
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        AuditLogService::log('role.permissions_update', $role, [
            'permissions_count' => count($permissions),
        ], Auth::id(), $request);

        return response()->json([
            'message' => 'Role permissions updated successfully.',
            'data' => new RoleResource($role->load(['permissions'])),
            'status' => 200,
        ], 200);
    }

    protected function authorizePermission(string $permission): void
    {
        if (! Auth::user()?->can($permission)) {
            abort(403, 'You do not have the required permissions.');
        }
    }
}
