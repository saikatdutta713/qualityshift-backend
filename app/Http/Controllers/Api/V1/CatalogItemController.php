<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\CatalogItem;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class CatalogItemController extends Controller
{
    /**
     * List catalog items (industries, standards, departments).
     */
    public function index(Request $request): JsonResponse
    {
        $query = CatalogItem::query()->orderBy('sort_order')->orderBy('name');

        if ($type = $request->input('type')) {
            $query->where('type', $type);
        }

        if ($request->boolean('active_only')) {
            $query->where('is_active', true);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('name', 'like', "%{$search}%")
                  ->orWhere('code', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'data' => $query->get(),
            'status' => 200,
        ], 200);
    }

    /**
     * Create a new catalog item (Owner / settings.update).
     */
    public function store(Request $request): JsonResponse
    {
        $this->authorizeManage();

        $validated = $request->validate([
            'type' => ['required', 'string', Rule::in(['industry', 'standard', 'department'])],
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('catalog_items', 'name')
                    ->where('type', $request->input('type'))
                    ->whereNull('deleted_at'),
            ],
            'code' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        if (! isset($validated['sort_order'])) {
            $maxOrder = CatalogItem::where('type', $validated['type'])->max('sort_order') ?? 0;
            $validated['sort_order'] = $maxOrder + 1;
        }

        $item = CatalogItem::create([
            'type' => $validated['type'],
            'name' => trim($validated['name']),
            'code' => isset($validated['code']) ? strtoupper(trim($validated['code'])) : null,
            'description' => $validated['description'] ?? null,
            'sort_order' => $validated['sort_order'],
            'is_active' => $validated['is_active'] ?? true,
        ]);

        AuditLogService::log('catalog.create', $item, [
            'type' => $item->type,
            'name' => $item->name,
        ], Auth::id(), $request);

        return response()->json([
            'message' => 'Catalog item created successfully.',
            'data' => $item,
            'status' => 201,
        ], 201);
    }

    /**
     * Update an existing catalog item.
     */
    public function update(Request $request, CatalogItem $catalog): JsonResponse
    {
        $this->authorizeManage();

        $validated = $request->validate([
            'name' => [
                'required',
                'string',
                'max:255',
                Rule::unique('catalog_items', 'name')
                    ->where('type', $catalog->type)
                    ->whereNull('deleted_at')
                    ->ignore($catalog->id),
            ],
            'code' => ['nullable', 'string', 'max:50'],
            'description' => ['nullable', 'string', 'max:500'],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
            'is_active' => ['sometimes', 'boolean'],
        ]);

        $catalog->update([
            'name' => trim($validated['name']),
            'code' => isset($validated['code']) ? strtoupper(trim($validated['code'])) : null,
            'description' => $validated['description'] ?? $catalog->description,
            'sort_order' => $validated['sort_order'] ?? $catalog->sort_order,
            'is_active' => $validated['is_active'] ?? $catalog->is_active,
        ]);

        AuditLogService::log('catalog.update', $catalog, [
            'type' => $catalog->type,
            'name' => $catalog->name,
        ], Auth::id(), $request);

        return response()->json([
            'message' => 'Catalog item updated successfully.',
            'data' => $catalog,
            'status' => 200,
        ], 200);
    }

    /**
     * Delete a catalog item.
     */
    public function destroy(Request $request, CatalogItem $catalog): JsonResponse
    {
        $this->authorizeManage();

        AuditLogService::log('catalog.delete', $catalog, [
            'type' => $catalog->type,
            'name' => $catalog->name,
        ], Auth::id(), $request);

        $catalog->delete();

        return response()->json([
            'message' => 'Catalog item deleted successfully.',
            'status' => 200,
        ], 200);
    }

    protected function authorizeManage(): void
    {
        $user = Auth::user();
        if (! $user || (! $user->hasRole('Owner') && ! $user->can('settings.update'))) {
            abort(403, 'You do not have permission to manage catalogs.');
        }
    }
}
