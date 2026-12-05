<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\PermissionResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;

class PermissionController extends Controller
{
    /**
     * Display a flat listing of all permissions.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizePermission('permissions.view');

        $permissions = Permission::orderBy('name')->get();

        return PermissionResource::collection($permissions);
    }

    /**
     * Display permissions grouped by domain category.
     */
    public function grouped(Request $request): JsonResponse
    {
        $this->authorizePermission('permissions.view');

        $permissions = Permission::orderBy('name')->get();

        $grouped = [];
        foreach ($permissions as $permission) {
            $parts = explode('.', (string) $permission->name);
            $group = count($parts) > 1 ? $parts[0] : 'general';

            if (! isset($grouped[$group])) {
                $grouped[$group] = [];
            }

            $grouped[$group][] = new PermissionResource($permission);
        }

        return response()->json([
            'data' => $grouped,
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
