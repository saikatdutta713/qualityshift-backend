<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\MasterDocument;
use App\Models\MasterFolder;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class MasterFolderController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $this->authorizeLibraryAccess('documents.view');

        $includeArchived = $request->boolean('include_archived');

        $query = MasterFolder::withCount(['documents' => function ($q) use ($includeArchived) {
            if (! $includeArchived) {
                $q->where('is_archived', false);
            }
        }])->orderBy('sort_order')->orderBy('name');

        if (! $includeArchived) {
            $query->where('is_archived', false);
        }

        return response()->json([
            'data' => $query->get(),
            'status' => 200,
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeOwnerOnly();

        $validated = $request->validate([
            'parent_id' => ['nullable', 'integer', 'exists:master_folders,id'],
            'name' => ['required', 'string', 'max:255'],
            'folder_type' => ['sometimes', 'string', Rule::in(['standard', 'industry', 'department', 'custom'])],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        if (! isset($validated['sort_order'])) {
            $validated['sort_order'] = (MasterFolder::where('parent_id', $validated['parent_id'] ?? null)->max('sort_order') ?? 0) + 1;
        }

        $folder = MasterFolder::create([
            'parent_id' => $validated['parent_id'] ?? null,
            'name' => trim($validated['name']),
            'folder_type' => $validated['folder_type'] ?? 'custom',
            'sort_order' => $validated['sort_order'],
            'created_by' => Auth::id(),
        ]);

        AuditLogService::log('master_folder.create', $folder, ['name' => $folder->name], Auth::id(), $request);

        return response()->json([
            'message' => 'Folder created successfully.',
            'data' => $folder->loadCount('documents'),
            'status' => 201,
        ], 201);
    }

    public function update(Request $request, MasterFolder $folder): JsonResponse
    {
        $this->authorizeOwnerOnly();

        $validated = $request->validate([
            'name' => ['sometimes', 'required', 'string', 'max:255'],
            'parent_id' => ['sometimes', 'nullable', 'integer', 'exists:master_folders,id'],
            'folder_type' => ['sometimes', 'string', Rule::in(['standard', 'industry', 'department', 'custom'])],
            'sort_order' => ['sometimes', 'integer', 'min:0'],
        ]);

        if (isset($validated['parent_id']) && (int) $validated['parent_id'] === $folder->id) {
            return response()->json(['message' => 'A folder cannot be its own parent.', 'status' => 422], 422);
        }

        $folder->update($validated);

        AuditLogService::log('master_folder.update', $folder, ['name' => $folder->name], Auth::id(), $request);

        return response()->json([
            'message' => 'Folder updated successfully.',
            'data' => $folder->loadCount('documents'),
            'status' => 200,
        ], 200);
    }

    public function reorder(Request $request): JsonResponse
    {
        $this->authorizeOwnerOnly();

        $validated = $request->validate([
            'ordered_ids' => ['required', 'array', 'min:1'],
            'ordered_ids.*' => ['integer', 'exists:master_folders,id'],
        ]);

        foreach ($validated['ordered_ids'] as $index => $id) {
            MasterFolder::where('id', $id)->update(['sort_order' => $index + 1]);
        }

        return response()->json(['message' => 'Folders reordered successfully.', 'status' => 200], 200);
    }

    public function duplicate(Request $request, MasterFolder $folder): JsonResponse
    {
        $this->authorizeOwnerOnly();

        $copy = $this->duplicateFolderRecursive($folder, $folder->parent_id, Auth::id(), true);

        AuditLogService::log('master_folder.duplicate', $copy, ['source_id' => $folder->id], Auth::id(), $request);

        return response()->json([
            'message' => 'Folder duplicated successfully.',
            'data' => $copy->loadCount('documents'),
            'status' => 201,
        ], 201);
    }

    protected function duplicateFolderRecursive(MasterFolder $source, ?int $targetParentId, ?int $userId, bool $isRoot): MasterFolder
    {
        $nextOrder = (MasterFolder::where('parent_id', $targetParentId)->max('sort_order') ?? 0) + 1;
        $copy = MasterFolder::create([
            'parent_id' => $targetParentId,
            'name' => $isRoot ? "{$source->name} (Copy)" : $source->name,
            'folder_type' => $source->folder_type,
            'sort_order' => $nextOrder,
            'created_by' => $userId,
        ]);

        foreach ($source->documents()->where('is_archived', false)->get() as $doc) {
            $docCopy = $doc->replicate(['published_at']);
            $docCopy->folder_id = $copy->id;
            $docCopy->status = 'draft';
            $docCopy->current_version = 1;
            $docCopy->created_by = $userId;
            $docCopy->updated_by = $userId;
            $docCopy->save();
        }

        foreach ($source->children()->where('is_archived', false)->get() as $child) {
            $this->duplicateFolderRecursive($child, $copy->id, $userId, false);
        }

        return $copy;
    }

    public function archive(Request $request, MasterFolder $folder): JsonResponse
    {
        $this->authorizeOwnerOnly();

        $folder->update(['is_archived' => true]);
        MasterDocument::where('folder_id', $folder->id)->update(['is_archived' => true]);

        AuditLogService::log('master_folder.archive', $folder, ['name' => $folder->name], Auth::id(), $request);

        return response()->json(['message' => 'Folder archived.', 'status' => 200], 200);
    }

    public function restore(Request $request, MasterFolder $folder): JsonResponse
    {
        $this->authorizeOwnerOnly();

        $folder->update(['is_archived' => false]);
        MasterDocument::where('folder_id', $folder->id)->update(['is_archived' => false]);

        AuditLogService::log('master_folder.restore', $folder, ['name' => $folder->name], Auth::id(), $request);

        return response()->json(['message' => 'Folder restored.', 'status' => 200], 200);
    }

    public function destroy(Request $request, MasterFolder $folder): JsonResponse
    {
        $this->authorizeOwnerOnly();

        AuditLogService::log('master_folder.delete', $folder, ['name' => $folder->name], Auth::id(), $request);
        $folder->delete();

        return response()->json(['message' => 'Folder deleted.', 'status' => 200], 200);
    }

    protected function authorizeLibraryAccess(string $permission): void
    {
        $user = Auth::user();
        if (! $user || (! $user->hasRole('Owner') && ! $user->hasRole('Staff')) || ! $user->can($permission)) {
            abort(403, 'You do not have permission to access the Master Library.');
        }
    }

    protected function authorizeOwnerOnly(): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasRole('Owner')) {
            abort(403, 'Only the Owner can modify Master Library folders.');
        }
    }
}
