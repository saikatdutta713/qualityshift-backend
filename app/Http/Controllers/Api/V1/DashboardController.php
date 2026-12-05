<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use App\Models\ClientOrganization;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class DashboardController extends Controller
{
    /**
     * Get live summary metrics tailored to user role.
     */
    public function summary(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = Auth::user();

        if (! $user->can('dashboard.view')) {
            abort(403, 'You do not have permission to view the dashboard.');
        }

        $summary = [
            'role' => $user->roles->pluck('name')->first() ?? 'User',
            'effective_roles' => $user->roles->pluck('name')->all(),
        ];

        // Owner metrics
        if ($user->hasRole('Owner')) {
            $summary['metrics'] = [
                'total_users' => User::count(),
                'active_users' => User::where('status', 'active')->count(),
                'total_clients' => ClientOrganization::count(),
                'active_clients' => ClientOrganization::where('status', 'active')->count(),
                'total_roles' => Role::count(),
                'total_permissions' => Permission::count(),
                'total_audit_logs' => AuditLog::count(),
            ];
            $summary['recent_audit_logs'] = AuditLogResource::collection(
                AuditLog::with('user')->latest('id')->limit(5)->get()
            );
        }
        // Staff metrics (scoped to assigned clients only)
        elseif ($user->hasRole('Staff')) {
            $summary['metrics'] = [
                'total_users' => User::count(),
                'total_clients' => $user->assignedClients()->count(),
                'active_clients' => $user->assignedClients()->where('status', 'active')->count(),
                'assigned_documents' => 0,
            ];
        }
        // Client metrics
        elseif ($user->hasRole('Client')) {
            $org = $user->clientOrganization;
            $summary['metrics'] = [
                'organization_name' => $org?->name ?? 'Unassigned',
                'organization_status' => $org?->status ?? 'N/A',
                'payment_status' => $org?->payment_status ?? 'pending',
                'workspace_access_mode' => $org?->workspaceAccessMode() ?? 'locked',
                'organization_members' => $org ? User::where('client_organization_id', $org->id)->count() : 0,
                'pending_documents' => 0,
            ];
        }
        // Auditor metrics (strictly scoped to single assigned client, no cross-tenant logs)
        elseif ($user->hasRole('Auditor')) {
            $org = $user->clientOrganization;
            $summary['metrics'] = [
                'organization_name' => $org?->name ?? 'Unassigned',
                'access_expires_at' => $user->access_expires_at?->toISOString(),
                'allow_pdf_download' => (bool) $user->allow_pdf_download,
            ];
        } else {
            $summary['metrics'] = [
                'status' => 'Authorized User',
            ];
        }

        return response()->json([
            'data' => $summary,
            'status' => 200,
        ], 200);
    }
}
