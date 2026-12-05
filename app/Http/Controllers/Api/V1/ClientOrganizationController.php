<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Clients\CreateClientRequest;
use App\Http\Requests\Clients\UpdateClientRequest;
use App\Http\Requests\Clients\UpdateClientStatusRequest;
use App\Http\Resources\ClientOrganizationResource;
use App\Models\ClientOrganization;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Support\Facades\Auth;

class ClientOrganizationController extends Controller
{
    /**
     * Display a listing of client organizations.
     */
    public function index(Request $request): AnonymousResourceCollection
    {
        $this->authorize('viewAny', ClientOrganization::class);

        $user = Auth::user();
        $query = ClientOrganization::withCount('users');

        // Staff see only their assigned clients; Owner sees all clients
        if ($user && $user->hasRole('Staff') && ! $user->hasRole('Owner')) {
            $query->whereHas('assignedStaff', fn ($q) => $q->where('users.id', $user->id));
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%");
            });
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        $perPage = min(max((int) $request->input('per_page', 15), 1), 100);
        $clients = $query->latest('id')->paginate($perPage);

        return ClientOrganizationResource::collection($clients);
    }

    /**
     * Check if a client code is available and suggest the next available suffix if taken.
     */
    public function checkCode(Request $request): JsonResponse
    {
        $this->authorize('viewAny', ClientOrganization::class);

        $code = strtoupper(trim((string) $request->input('code', '')));
        $ignoreId = $request->input('ignore_id');

        if ($code === '') {
            return response()->json([
                'available' => false,
                'suggested_code' => null,
            ], 200);
        }

        $exists = ClientOrganization::where('code', $code)
            ->when($ignoreId, fn ($q) => $q->where('id', '!=', (int) $ignoreId))
            ->exists();

        if (! $exists) {
            return response()->json([
                'available' => true,
                'suggested_code' => $code,
            ], 200);
        }

        $base = preg_replace('/-\d+$/', '', $code) ?: $code;
        $counter = 2;
        do {
            $candidate = sprintf('%s-%02d', $base, $counter);
            $taken = ClientOrganization::where('code', $candidate)
                ->when($ignoreId, fn ($q) => $q->where('id', '!=', (int) $ignoreId))
                ->exists();
            $counter++;
        } while ($taken && $counter <= 99);

        return response()->json([
            'available' => false,
            'suggested_code' => $candidate,
        ], 200);
    }

    /**
     * Store a newly created client organization.
     */
    public function store(CreateClientRequest $request): JsonResponse
    {
        $client = ClientOrganization::create($request->validated());

        AuditLogService::log('client.create', $client, [
            'name' => $client->name,
            'code' => $client->code,
        ], Auth::id(), $request);

        return response()->json([
            'message' => 'Client organization created successfully.',
            'data' => new ClientOrganizationResource($client),
            'status' => 201,
        ], 201);
    }

    /**
     * Display the specified client organization.
     * Enforces tenant isolation via ClientOrganizationPolicy::view.
     */
    public function show(ClientOrganization $client): JsonResponse
    {
        $this->authorize('view', $client);

        return response()->json([
            'data' => new ClientOrganizationResource($client->loadCount('users')),
            'status' => 200,
        ], 200);
    }

    /**
     * Update the specified client organization.
     */
    public function update(UpdateClientRequest $request, ClientOrganization $client): JsonResponse
    {
        $this->authorize('update', $client);

        $client->update($request->validated());

        AuditLogService::log('client.update', $client, [
            'name' => $client->name,
            'code' => $client->code,
        ], Auth::id(), $request);

        return response()->json([
            'message' => 'Client organization updated successfully.',
            'data' => new ClientOrganizationResource($client),
            'status' => 200,
        ], 200);
    }

    /**
     * Update client organization status.
     */
    public function updateStatus(UpdateClientStatusRequest $request, ClientOrganization $client): JsonResponse
    {
        $this->authorize('manageStatus', $client);

        $status = $request->validated('status');
        $client->update(['status' => $status]);

        AuditLogService::log('client.status_update', $client, [
            'new_status' => $status,
        ], Auth::id(), $request);

        return response()->json([
            'message' => "Client organization status updated to {$status}.",
            'data' => new ClientOrganizationResource($client),
            'status' => 200,
        ], 200);
    }
}
