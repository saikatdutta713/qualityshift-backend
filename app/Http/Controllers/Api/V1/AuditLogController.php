<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\AuditLogResource;
use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;

class AuditLogController extends Controller
{
    /**
     * Display a paginated listing of audit logs with filters.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorizePermission('audit-logs.view');

        $query = AuditLog::with('user');

        if ($action = $request->input('action')) {
            $query->where('action', 'like', "%{$action}%");
        }

        if ($userId = $request->input('user_id')) {
            $query->where('user_id', $userId);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('action', 'like', "%{$search}%")
                  ->orWhere('ip_address', 'like', "%{$search}%")
                  ->orWhere('auditable_type', 'like', "%{$search}%");
            });
        }

        if ($from = $request->input('date_from')) {
            $query->where('created_at', '>=', $from);
        }

        if ($to = $request->input('date_to')) {
            $query->where('created_at', '<=', $to);
        }

        $perPage = min(max((int) $request->input('per_page', 20), 1), 100);
        $logs = $query->latest('id')->paginate($perPage);

        return AuditLogResource::collection($logs);
    }

    /**
     * Export audit logs.
     */
    public function export(Request $request): JsonResponse
    {
        $this->authorizePermission('audit-logs.export');

        $logs = AuditLog::with('user')
            ->latest('id')
            ->limit(500)
            ->get();

        return response()->json([
            'message' => 'Audit logs retrieved for export.',
            'data' => AuditLogResource::collection($logs),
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
