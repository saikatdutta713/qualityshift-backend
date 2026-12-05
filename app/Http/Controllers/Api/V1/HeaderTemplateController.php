<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\DocumentHeaderTemplate;
use App\Services\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class HeaderTemplateController extends Controller
{
    public function index(): JsonResponse
    {
        $this->authorizeLibraryAccess('documents.view');

        $templates = DocumentHeaderTemplate::orderByDesc('is_default')
            ->orderBy('name')
            ->get();

        return response()->json([
            'data' => $templates,
            'status' => 200,
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeOwnerOnly();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'standard_name' => ['nullable', 'string', 'max:120'],
            'header_html' => ['required', 'string'],
            'footer_html' => ['required', 'string'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['is_default'])) {
            DocumentHeaderTemplate::query()->update(['is_default' => false]);
        }

        $template = DocumentHeaderTemplate::create([
            ...$validated,
            'is_default' => (bool) ($validated['is_default'] ?? false),
            'created_by' => Auth::id(),
        ]);

        AuditLogService::log('header_template.create', $template, ['name' => $template->name], Auth::id(), $request);

        return response()->json([
            'message' => 'Header & Footer template created successfully.',
            'data' => $template,
            'status' => 201,
        ], 201);
    }

    public function update(Request $request, DocumentHeaderTemplate $headerTemplate): JsonResponse
    {
        $this->authorizeOwnerOnly();

        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'standard_name' => ['nullable', 'string', 'max:120'],
            'header_html' => ['required', 'string'],
            'footer_html' => ['required', 'string'],
            'is_default' => ['sometimes', 'boolean'],
        ]);

        if (! empty($validated['is_default'])) {
            DocumentHeaderTemplate::where('id', '!=', $headerTemplate->id)->update(['is_default' => false]);
        }

        $headerTemplate->update($validated);

        AuditLogService::log('header_template.update', $headerTemplate, ['name' => $headerTemplate->name], Auth::id(), $request);

        return response()->json([
            'message' => 'Header & Footer template updated successfully.',
            'data' => $headerTemplate,
            'status' => 200,
        ], 200);
    }

    public function destroy(Request $request, DocumentHeaderTemplate $headerTemplate): JsonResponse
    {
        $this->authorizeOwnerOnly();

        if ($headerTemplate->is_default) {
            return response()->json([
                'message' => 'Cannot delete the default Header & Footer template.',
                'status' => 422,
            ], 422);
        }

        AuditLogService::log('header_template.delete', $headerTemplate, ['name' => $headerTemplate->name], Auth::id(), $request);
        $headerTemplate->delete();

        return response()->json([
            'message' => 'Header & Footer template deleted.',
            'status' => 200,
        ], 200);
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
            abort(403, 'Only the Owner can manage Master Header & Footer templates.');
        }
    }
}
