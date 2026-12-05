<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Users\AssignUserRolesRequest;
use App\Http\Requests\Users\CreateUserRequest;
use App\Http\Requests\Users\UpdateUserRequest;
use App\Http\Requests\Users\UpdateUserStatusRequest;
use App\Http\Resources\UserResource;
use App\Models\User;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\PermissionRegistrar;

class UserController extends Controller
{
    /**
     * Display a paginated listing of users with filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', User::class);

        $query = User::with(['roles', 'clientOrganization', 'assignedClients']);

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('email', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($role = $request->input('role')) {
            $query->whereHas('roles', function ($q) use ($role) {
                $q->where('name', $role);
            });
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
        $users = $query->latest('id')->paginate($perPage);

        return UserResource::collection($users);
    }

    /**
     * Store a newly created user.
     */
    public function store(CreateUserRequest $request): JsonResponse
    {
        $validated = $request->validated();
        $roles = $validated['roles'] ?? [];
        $clientOrgId = $validated['client_organization_id'] ?? null;

        if ($errorResponse = $this->validateRoleTenantConstraints($roles, $clientOrgId)) {
            return $errorResponse;
        }

        $user = User::create([
            'name' => $validated['name'],
            'email' => $validated['email'],
            'password' => Hash::make($validated['password']),
            'status' => $validated['status'] ?? 'active',
            'client_organization_id' => $clientOrgId,
            'access_expires_at' => $validated['access_expires_at'] ?? null,
            'allow_pdf_download' => (bool) ($validated['allow_pdf_download'] ?? false),
        ]);

        if (! empty($roles)) {
            $user->syncRoles($roles);
        }

        if (isset($validated['assigned_client_ids'])) {
            $user->assignedClients()->sync($validated['assigned_client_ids']);
        }

        AuditLogService::log('user.create', $user, [
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $user->roles->pluck('name')->all(),
        ], Auth::id(), $request);

        return response()->json([
            'message' => 'User created successfully.',
            'data' => new UserResource($user->load(['roles', 'clientOrganization', 'assignedClients'])),
            'status' => 201,
        ], 201);
    }

    /**
     * Display the specified user.
     */
    public function show(User $user): JsonResponse
    {
        $this->authorize('view', $user);

        return response()->json([
            'data' => new UserResource($user->load(['roles', 'clientOrganization', 'assignedClients'])),
            'status' => 200,
        ], 200);
    }

    /**
     * Update the specified user.
     */
    public function update(UpdateUserRequest $request, User $user): JsonResponse
    {
        $validated = $request->validated();
        $clientOrgId = array_key_exists('client_organization_id', $validated)
            ? $validated['client_organization_id']
            : $user->client_organization_id;

        $currentRoles = $user->roles->pluck('name')->all();
        if ($errorResponse = $this->validateRoleTenantConstraints($currentRoles, $clientOrgId, $user->id)) {
            return $errorResponse;
        }

        $updates = [
            'name' => $validated['name'],
            'email' => $validated['email'],
        ];

        if (! empty($validated['password'])) {
            $updates['password'] = Hash::make($validated['password']);
        }

        if (array_key_exists('client_organization_id', $validated)) {
            $updates['client_organization_id'] = $validated['client_organization_id'];
        }

        if (array_key_exists('access_expires_at', $validated)) {
            $updates['access_expires_at'] = $validated['access_expires_at'];
        }

        if (array_key_exists('allow_pdf_download', $validated)) {
            $updates['allow_pdf_download'] = (bool) $validated['allow_pdf_download'];
        }

        $user->update($updates);

        if (array_key_exists('assigned_client_ids', $validated)) {
            $user->assignedClients()->sync($validated['assigned_client_ids'] ?? []);
        }

        AuditLogService::log('user.update', $user, [
            'updated_fields' => array_keys($updates),
        ], Auth::id(), $request);

        return response()->json([
            'message' => 'User updated successfully.',
            'data' => new UserResource($user->load(['roles', 'clientOrganization', 'assignedClients'])),
            'status' => 200,
        ], 200);
    }

    /**
     * Update user account status (active/inactive).
     */
    public function updateStatus(UpdateUserStatusRequest $request, User $user): JsonResponse
    {
        $status = $request->validated('status');

        if ($user->hasRole('Owner') && $status === 'inactive') {
            $activeOwnerCount = User::role('Owner')->where('status', 'active')->count();
            if ($activeOwnerCount <= 1) {
                return response()->json([
                    'message' => 'Cannot deactivate the sole active Owner account.',
                    'status' => 422,
                ], 422);
            }
        }

        $user->update(['status' => $status]);

        AuditLogService::log('user.status_update', $user, [
            'new_status' => $status,
        ], Auth::id(), $request);

        return response()->json([
            'message' => "User status updated to {$status}.",
            'data' => new UserResource($user->load(['roles', 'clientOrganization'])),
            'status' => 200,
        ], 200);
    }

    /**
     * Assign / synchronize roles for the user.
     */
    public function assignRoles(AssignUserRolesRequest $request, User $user): JsonResponse
    {
        $roles = $request->validated('roles');

        if ($errorResponse = $this->validateRoleTenantConstraints($roles, $user->client_organization_id, $user->id)) {
            return $errorResponse;
        }

        // Prevent sole owner from stripping Owner role from themselves
        if (Auth::id() === $user->id && $user->hasRole('Owner') && ! in_array('Owner', $roles, true)) {
            $ownerCount = User::role('Owner')->where('status', 'active')->count();
            if ($ownerCount <= 1) {
                return response()->json([
                    'message' => 'You cannot remove the Owner role from your own account while being the sole Owner.',
                    'status' => 422,
                ], 422);
            }
        }

        $user->syncRoles($roles);
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        AuditLogService::log('user.roles_update', $user, [
            'assigned_roles' => $roles,
        ], Auth::id(), $request);

        return response()->json([
            'message' => 'User roles updated successfully.',
            'data' => new UserResource($user->load(['roles', 'clientOrganization', 'assignedClients'])),
            'status' => 200,
        ], 200);
    }

    /**
     * Enforce Client 2-account limit and Auditor single-client requirement.
     */
    protected function validateRoleTenantConstraints(array $roles, ?int $clientOrgId, ?int $ignoreUserId = null): ?JsonResponse
    {
        if (in_array('Client', $roles, true)) {
            if (! $clientOrgId) {
                return response()->json([
                    'message' => 'A Client user must be assigned to a client organization.',
                    'status' => 422,
                ], 422);
            }

            $existingClientUsers = User::role('Client')
                ->where('client_organization_id', $clientOrgId)
                ->when($ignoreUserId, fn ($q) => $q->where('id', '!=', $ignoreUserId))
                ->count();

            if ($existingClientUsers >= 2) {
                return response()->json([
                    'message' => 'Each client organization is limited to at most 2 client user accounts.',
                    'status' => 422,
                ], 422);
            }
        }

        if (in_array('Auditor', $roles, true) && ! $clientOrgId) {
            return response()->json([
                'message' => 'An Auditor account must be bound to exactly one client organization.',
                'status' => 422,
            ], 422);
        }

        return null;
    }

    /**
     * Soft delete the specified user.
     */
    public function destroy(Request $request, User $user): JsonResponse
    {
        $this->authorize('delete', $user);

        if ($user->hasRole('Owner')) {
            $ownerCount = User::role('Owner')->where('status', 'active')->count();
            if ($ownerCount <= 1) {
                return response()->json([
                    'message' => 'Cannot delete the sole Owner account.',
                    'status' => 422,
                ], 422);
            }
        }

        AuditLogService::log('user.delete', $user, [
            'email' => $user->email,
        ], Auth::id(), $request);

        $user->delete();

        return response()->json([
            'message' => 'User deleted successfully.',
            'status' => 200,
        ], 200);
    }
}
