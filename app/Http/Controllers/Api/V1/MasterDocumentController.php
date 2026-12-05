<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\ClientOrganization;
use App\Models\DocumentHeaderTemplate;
use App\Models\MasterDocument;
use App\Models\MasterDocumentVersion;
use App\Services\AuditLogService;
use App\Services\DocumentImportService;
use App\Services\DocumentRenderService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\Rule;

class MasterDocumentController extends Controller
{
    public function __construct(
        protected DocumentImportService $importService,
        protected DocumentRenderService $renderService
    ) {}

    public function index(Request $request): JsonResponse
    {
        $this->authorizeLibraryAccess('documents.view');

        $query = MasterDocument::with(['folder:id,name,folder_type', 'headerTemplate:id,name'])
            ->withCount('versions')
            ->orderBy('sort_order')
            ->orderBy('title');

        if ($request->boolean('archived')) {
            $query->where('is_archived', true);
        } else {
            $query->where('is_archived', false);
        }

        if ($request->filled('folder_id')) {
            $query->where('folder_id', (int) $request->input('folder_id'));
        }

        if ($docType = $request->input('doc_type')) {
            $query->where('doc_type', $docType);
        }

        if ($status = $request->input('status')) {
            $query->where('status', $status);
        }

        if ($standard = $request->input('standard')) {
            $query->whereJsonContains('standards', $standard);
        }

        if ($industry = $request->input('industry')) {
            $query->whereJsonContains('industries', $industry);
        }

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('title', 'like', "%{$search}%")
                  ->orWhere('doc_code', 'like', "%{$search}%")
                  ->orWhere('department', 'like', "%{$search}%");
            });
        }

        return response()->json([
            'data' => $query->get(),
            'status' => 200,
        ], 200);
    }

    public function store(Request $request): JsonResponse
    {
        $this->authorizeLibraryAccess('documents.create');

        $user = Auth::user();
        $validated = $request->validate([
            'folder_id' => ['nullable', 'integer', 'exists:master_folders,id'],
            'header_template_id' => ['nullable', 'integer', 'exists:document_header_templates,id'],
            'title' => ['required', 'string', 'max:255'],
            'doc_code' => ['nullable', 'string', 'max:80'],
            'doc_type' => ['required', 'string', Rule::in(['sop', 'record'])],
            'department' => ['nullable', 'string', 'max:120'],
            'standards' => ['nullable', 'array'],
            'standards.*' => ['string', 'max:120'],
            'industries' => ['nullable', 'array'],
            'industries.*' => ['string', 'max:120'],
            'page_orientation' => ['sometimes', 'string', Rule::in(['portrait', 'landscape'])],
            'content_html' => ['nullable', 'string'],
            'editable_sections' => ['nullable', 'array'],
        ]);

        $headerId = $validated['header_template_id']
            ?? DocumentHeaderTemplate::where('is_default', true)->value('id');

        $nextOrder = (MasterDocument::where('folder_id', $validated['folder_id'] ?? null)->max('sort_order') ?? 0) + 1;

        $doc = MasterDocument::create([
            'folder_id' => $validated['folder_id'] ?? null,
            'header_template_id' => $headerId,
            'title' => trim($validated['title']),
            'doc_code' => $validated['doc_code'] ?? null,
            'doc_type' => $validated['doc_type'],
            'department' => $validated['department'] ?? null,
            'standards' => $validated['standards'] ?? [],
            'industries' => $validated['industries'] ?? [],
            'page_orientation' => $validated['page_orientation'] ?? ($validated['doc_type'] === 'record' ? 'landscape' : 'portrait'),
            'status' => 'draft',
            'current_version' => 1,
            'content_html' => $validated['content_html'] ?? '<p>Start authoring your controlled document here...</p>',
            'editable_sections' => $validated['editable_sections'] ?? [],
            'source_format' => 'manual',
            'sort_order' => $nextOrder,
            'created_by' => $user->id,
            'updated_by' => $user->id,
        ]);

        MasterDocumentVersion::create([
            'master_document_id' => $doc->id,
            'version_number' => 1,
            'content_html' => $doc->content_html,
            'change_note' => 'Initial document created',
            'status' => 'draft',
            'created_by' => $user->id,
        ]);

        AuditLogService::log('master_document.create', $doc, ['title' => $doc->title], $user->id, $request);

        return response()->json([
            'message' => 'Master document created successfully.',
            'data' => $doc->load(['folder:id,name,folder_type', 'headerTemplate:id,name']),
            'status' => 201,
        ], 201);
    }

    public function import(Request $request): JsonResponse
    {
        $this->authorizeLibraryAccess('documents.upload');

        $request->validate([
            'files' => ['required', 'array', 'min:1'],
            'files.*' => ['file', 'max:20480'], // 20 MB per file
            'folder_id' => ['nullable', 'integer', 'exists:master_folders,id'],
            'doc_type' => ['nullable', 'string', Rule::in(['sop', 'record'])],
            'standards' => ['nullable', 'array'],
            'industries' => ['nullable', 'array'],
        ]);

        $user = Auth::user();
        $folderId = $request->filled('folder_id') ? (int) $request->input('folder_id') : null;
        $defaults = array_filter([
            'doc_type' => $request->input('doc_type'),
            'standards' => $request->input('standards'),
            'industries' => $request->input('industries'),
        ], fn ($v) => $v !== null);

        $imported = [];
        $errors = [];

        foreach ($request->file('files', []) as $file) {
            $originalName = $file->getClientOriginalName();
            $ext = strtolower($file->getClientOriginalExtension());

            try {
                if ($ext === 'zip') {
                    $docsFromZip = $this->importService->importZip(
                        $file->getRealPath(),
                        $folderId,
                        $user->id,
                        $defaults
                    );
                    foreach ($docsFromZip as $doc) {
                        $imported[] = $doc->load(['folder:id,name,folder_type', 'headerTemplate:id,name']);
                    }
                } else {
                    $converted = $this->importService->convertFile($file->getRealPath(), $originalName);
                    $doc = $this->importService->persistConvertedDocument(
                        $converted,
                        $originalName,
                        $folderId,
                        $user->id,
                        $defaults
                    );
                    $imported[] = $doc->load(['folder:id,name,folder_type', 'headerTemplate:id,name']);
                }
            } catch (\Throwable $e) {
                $errors[] = [
                    'filename' => $originalName,
                    'error' => $e->getMessage(),
                ];
            }
        }

        AuditLogService::log('master_document.bulk_import', null, [
            'imported_count' => count($imported),
            'error_count' => count($errors),
        ], $user->id, $request);

        return response()->json([
            'message' => count($imported) . ' document(s) imported.',
            'data' => $imported,
            'errors' => $errors,
            'status' => 201,
        ], 201);
    }

    public function show(MasterDocument $document): JsonResponse
    {
        $this->authorizeLibraryAccess('documents.view');

        $document->load([
            'folder:id,name,folder_type',
            'headerTemplate',
            'versions.creator:id,name,email',
            'versions.reviewer:id,name,email',
        ]);

        return response()->json([
            'data' => $document,
            'status' => 200,
        ], 200);
    }

    public function update(Request $request, MasterDocument $document): JsonResponse
    {
        $this->authorizeLibraryAccess('documents.update');

        $user = Auth::user();
        $isOwner = $user->hasRole('Owner');

        $validated = $request->validate([
            'folder_id' => ['sometimes', 'nullable', 'integer', 'exists:master_folders,id'],
            'header_template_id' => ['sometimes', 'nullable', 'integer', 'exists:document_header_templates,id'],
            'title' => ['sometimes', 'required', 'string', 'max:255'],
            'doc_code' => ['sometimes', 'nullable', 'string', 'max:80'],
            'doc_type' => ['sometimes', 'required', 'string', Rule::in(['sop', 'record'])],
            'department' => ['sometimes', 'nullable', 'string', 'max:120'],
            'standards' => ['sometimes', 'array'],
            'industries' => ['sometimes', 'array'],
            'page_orientation' => ['sometimes', 'string', Rule::in(['portrait', 'landscape'])],
            'status' => ['sometimes', 'string', Rule::in(['draft', 'pending_review', 'issued', 'under_revision', 'obsolete'])],
            'content_html' => ['sometimes', 'nullable', 'string'],
            'editable_sections' => ['sometimes', 'nullable', 'array'],
            'change_note' => ['nullable', 'string', 'max:500'],
            'save_new_version' => ['sometimes', 'boolean'],
        ]);

        // Staff members suggest changes; only the Owner can publish directly or overwrite issued content
        if (! $isOwner) {
            if (array_key_exists('content_html', $validated)) {
                $nextVersion = ($document->versions()->max('version_number') ?? $document->current_version) + 1;
                $version = MasterDocumentVersion::create([
                    'master_document_id' => $document->id,
                    'version_number' => $nextVersion,
                    'content_html' => $validated['content_html'],
                    'change_note' => $validated['change_note'] ?? 'Suggested change by Staff',
                    'status' => 'suggested',
                    'created_by' => $user->id,
                ]);

                $document->update([
                    'status' => 'pending_review',
                    'updated_by' => $user->id,
                ]);

                AuditLogService::log('master_document.suggest_change', $document, [
                    'version_id' => $version->id,
                    'version_number' => $nextVersion,
                ], $user->id, $request);

                return response()->json([
                    'message' => 'Change suggested for Owner review.',
                    'data' => $document->fresh(['folder:id,name,folder_type', 'headerTemplate', 'versions.creator:id,name,email']),
                    'suggested_version' => $version,
                    'status' => 200,
                ], 200);
            }

            abort(403, 'Staff members can suggest content edits; only the Owner can publish or alter master metadata.');
        }

        $contentChanged = array_key_exists('content_html', $validated) && $validated['content_html'] !== $document->content_html;
        $shouldBumpVersion = $contentChanged || ! empty($validated['save_new_version']);

        $newVersionNum = $document->current_version;
        if ($shouldBumpVersion) {
            $newVersionNum = max($document->current_version, (int) $document->versions()->max('version_number')) + 1;
        }

        $fields = collect($validated)->except(['change_note', 'save_new_version'])->all();
        $fields['current_version'] = $newVersionNum;
        $fields['updated_by'] = $user->id;
        if (($fields['status'] ?? null) === 'issued' && ! $document->published_at) {
            $fields['published_by'] = $user->id;
            $fields['published_at'] = now();
        }

        $document->update($fields);

        if ($shouldBumpVersion) {
            MasterDocumentVersion::create([
                'master_document_id' => $document->id,
                'version_number' => $newVersionNum,
                'content_html' => $document->content_html,
                'change_note' => $validated['change_note'] ?? 'Updated master document',
                'status' => $document->status === 'issued' ? 'published' : 'draft',
                'created_by' => $user->id,
                'reviewed_by' => $document->status === 'issued' ? $user->id : null,
                'reviewed_at' => $document->status === 'issued' ? now() : null,
            ]);
        }

        AuditLogService::log('master_document.update', $document, [
            'version' => $newVersionNum,
            'status' => $document->status,
        ], $user->id, $request);

        return response()->json([
            'message' => 'Master document updated successfully.',
            'data' => $document->fresh(['folder:id,name,folder_type', 'headerTemplate', 'versions.creator:id,name,email']),
            'status' => 200,
        ], 200);
    }

    public function publish(Request $request, MasterDocument $document): JsonResponse
    {
        $this->authorizeOwnerPublish();

        $validated = $request->validate([
            'version_id' => ['nullable', 'integer', 'exists:master_document_versions,id'],
            'change_note' => ['nullable', 'string', 'max:500'],
        ]);

        $user = Auth::user();
        $version = ! empty($validated['version_id'])
            ? MasterDocumentVersion::where('master_document_id', $document->id)->findOrFail($validated['version_id'])
            : $document->versions()->first();

        $newVersionNum = $document->current_version;
        $contentToPublish = $document->content_html;

        if ($version && $version->status === 'suggested') {
            $contentToPublish = $version->content_html;
            $newVersionNum = $version->version_number;
            $version->update([
                'status' => 'published',
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
                'change_note' => $validated['change_note'] ?? $version->change_note,
            ]);
        } elseif ($version) {
            $version->update([
                'status' => 'published',
                'reviewed_by' => $user->id,
                'reviewed_at' => now(),
            ]);
        }

        $document->update([
            'content_html' => $contentToPublish,
            'current_version' => $newVersionNum,
            'status' => 'issued',
            'published_by' => $user->id,
            'published_at' => now(),
            'updated_by' => $user->id,
        ]);

        AuditLogService::log('master_document.publish', $document, [
            'version' => $newVersionNum,
        ], $user->id, $request);

        return response()->json([
            'message' => "Master document published (v{$newVersionNum}).",
            'data' => $document->fresh(['folder:id,name,folder_type', 'headerTemplate', 'versions.creator:id,name,email']),
            'status' => 200,
        ], 200);
    }

    public function rejectSuggestion(Request $request, MasterDocument $document, MasterDocumentVersion $version): JsonResponse
    {
        $this->authorizeOwnerPublish();

        if ($version->master_document_id !== $document->id || $version->status !== 'suggested') {
            return response()->json(['message' => 'Suggested version not found for this document.', 'status' => 422], 422);
        }

        $version->update([
            'status' => 'rejected',
            'reviewed_by' => Auth::id(),
            'reviewed_at' => now(),
        ]);

        if ($document->status === 'pending_review') {
            $document->update(['status' => $document->published_at ? 'issued' : 'draft']);
        }

        AuditLogService::log('master_document.reject_suggestion', $document, [
            'version_id' => $version->id,
        ], Auth::id(), $request);

        return response()->json([
            'message' => 'Suggested change rejected.',
            'data' => $document->fresh(['folder:id,name,folder_type', 'headerTemplate', 'versions.creator:id,name,email']),
            'status' => 200,
        ], 200);
    }

    public function restoreVersion(Request $request, MasterDocument $document, MasterDocumentVersion $version): JsonResponse
    {
        $this->authorizeOwnerPublish();

        if ($version->master_document_id !== $document->id) {
            return response()->json(['message' => 'Version does not belong to this document.', 'status' => 422], 422);
        }

        $nextVersion = max($document->current_version, (int) $document->versions()->max('version_number')) + 1;

        $document->update([
            'content_html' => $version->content_html,
            'current_version' => $nextVersion,
            'status' => 'under_revision',
            'updated_by' => Auth::id(),
        ]);

        MasterDocumentVersion::create([
            'master_document_id' => $document->id,
            'version_number' => $nextVersion,
            'content_html' => $version->content_html,
            'change_note' => "Restored from v{$version->version_number}",
            'status' => 'draft',
            'created_by' => Auth::id(),
        ]);

        return response()->json([
            'message' => "Restored v{$version->version_number} as v{$nextVersion}.",
            'data' => $document->fresh(['folder:id,name,folder_type', 'headerTemplate', 'versions.creator:id,name,email']),
            'status' => 200,
        ], 200);
    }

    public function replacePlaceholders(Request $request, MasterDocument $document): JsonResponse
    {
        $this->authorizeLibraryAccess('documents.update');

        $validated = $request->validate([
            'find' => ['required', 'string', 'min:1'],
            'replace_with' => ['required', 'string', 'min:1'],
        ]);

        $original = (string) $document->content_html;
        $count = substr_count($original, $validated['find']);
        $updatedHtml = str_replace($validated['find'], $validated['replace_with'], $original);

        if ($count > 0 && Auth::user()?->hasRole('Owner')) {
            $nextVersion = max($document->current_version, (int) $document->versions()->max('version_number')) + 1;
            $document->update([
                'content_html' => $updatedHtml,
                'current_version' => $nextVersion,
                'updated_by' => Auth::id(),
            ]);

            MasterDocumentVersion::create([
                'master_document_id' => $document->id,
                'version_number' => $nextVersion,
                'content_html' => $updatedHtml,
                'change_note' => "Replaced '{$validated['find']}' with {$validated['replace_with']} ({$count}x)",
                'status' => $document->status === 'issued' ? 'published' : 'draft',
                'created_by' => Auth::id(),
            ]);
        }

        return response()->json([
            'message' => "{$count} occurrence(s) replaced.",
            'replacements' => $count,
            'content_html' => $updatedHtml,
            'data' => $document->fresh(['folder:id,name,folder_type', 'headerTemplate', 'versions.creator:id,name,email']),
            'status' => 200,
        ], 200);
    }

    public function duplicate(Request $request, MasterDocument $document): JsonResponse
    {
        $this->authorizeOwnerPublish();

        $nextOrder = (MasterDocument::where('folder_id', $document->folder_id)->max('sort_order') ?? 0) + 1;
        $copy = $document->replicate(['published_at', 'published_by']);
        $copy->title = "{$document->title} (Copy)";
        $copy->status = 'draft';
        $copy->current_version = 1;
        $copy->sort_order = $nextOrder;
        $copy->created_by = Auth::id();
        $copy->updated_by = Auth::id();
        $copy->save();

        MasterDocumentVersion::create([
            'master_document_id' => $copy->id,
            'version_number' => 1,
            'content_html' => $copy->content_html,
            'change_note' => "Duplicated from document #{$document->id}",
            'status' => 'draft',
            'created_by' => Auth::id(),
        ]);

        return response()->json([
            'message' => 'Document duplicated.',
            'data' => $copy->load(['folder:id,name,folder_type', 'headerTemplate:id,name']),
            'status' => 201,
        ], 201);
    }

    public function archive(Request $request, MasterDocument $document): JsonResponse
    {
        $this->authorizeLibraryAccess('documents.archive');
        $document->update(['is_archived' => true, 'updated_by' => Auth::id()]);
        AuditLogService::log('master_document.archive', $document, ['title' => $document->title], Auth::id(), $request);

        return response()->json(['message' => 'Document archived.', 'status' => 200], 200);
    }

    public function restore(Request $request, MasterDocument $document): JsonResponse
    {
        $this->authorizeLibraryAccess('documents.restore');
        $document->update(['is_archived' => false, 'updated_by' => Auth::id()]);
        AuditLogService::log('master_document.restore', $document, ['title' => $document->title], Auth::id(), $request);

        return response()->json(['message' => 'Document restored.', 'status' => 200], 200);
    }

    public function reorder(Request $request): JsonResponse
    {
        $this->authorizeOwnerPublish();

        $validated = $request->validate([
            'ordered_ids' => ['required', 'array', 'min:1'],
            'ordered_ids.*' => ['integer', 'exists:master_documents,id'],
        ]);

        foreach ($validated['ordered_ids'] as $index => $id) {
            MasterDocument::where('id', $id)->update(['sort_order' => $index + 1]);
        }

        return response()->json(['message' => 'Documents reordered.', 'status' => 200], 200);
    }

    public function bulk(Request $request): JsonResponse
    {
        $this->authorizeOwnerPublish();

        $validated = $request->validate([
            'document_ids' => ['required', 'array', 'min:1'],
            'document_ids.*' => ['integer', 'exists:master_documents,id'],
            'action' => ['required', 'string', Rule::in(['tag', 'move', 'publish', 'archive', 'restore'])],
            'folder_id' => ['nullable', 'integer', 'exists:master_folders,id'],
            'standards' => ['nullable', 'array'],
            'industries' => ['nullable', 'array'],
            'doc_type' => ['nullable', 'string', Rule::in(['sop', 'record'])],
        ]);

        $docs = MasterDocument::whereIn('id', $validated['document_ids'])->get();
        $userId = Auth::id();

        foreach ($docs as $doc) {
            match ($validated['action']) {
                'move' => $doc->update(['folder_id' => $validated['folder_id'] ?? null, 'updated_by' => $userId]),
                'archive' => $doc->update(['is_archived' => true, 'updated_by' => $userId]),
                'restore' => $doc->update(['is_archived' => false, 'updated_by' => $userId]),
                'publish' => $doc->update([
                    'status' => 'issued',
                    'published_by' => $userId,
                    'published_at' => now(),
                    'updated_by' => $userId,
                ]),
                'tag' => $doc->update(array_filter([
                    'standards' => $validated['standards'] ?? null,
                    'industries' => $validated['industries'] ?? null,
                    'doc_type' => $validated['doc_type'] ?? null,
                    'updated_by' => $userId,
                ], fn ($v) => $v !== null)),
            };
        }

        AuditLogService::log('master_document.bulk_' . $validated['action'], null, [
            'count' => $docs->count(),
            'document_ids' => $validated['document_ids'],
        ], $userId, $request);

        return response()->json([
            'message' => "Bulk action '{$validated['action']}' applied to {$docs->count()} document(s).",
            'status' => 200,
        ], 200);
    }

    /**
     * Render a locked, watermarked A4 PDF preview for layout validation (3-Document Spike & Live Preview).
     */
    public function pdf(Request $request, MasterDocument $document): Response
    {
        $this->authorizeLibraryAccess('documents.view');

        $client = $request->filled('client_id')
            ? ClientOrganization::find((int) $request->input('client_id'))
            : null;

        $withWatermark = $request->boolean('watermark', true);
        $downloaderName = Auth::user()?->name ?? 'QualityShift';

        $pdfBytes = $this->renderService->renderPdfBytes($document, $client, $downloaderName, $withWatermark);
        $safeFilename = preg_replace('/[^a-zA-Z0-9_-]+/', '-', $document->title) ?: 'document';

        AuditLogService::log('master_document.pdf_preview', $document, [
            'client_id' => $client?->id,
            'watermark' => $withWatermark,
        ], Auth::id(), $request);

        return response($pdfBytes, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => "inline; filename=\"{$safeFilename}.pdf\"",
        ]);
    }

    protected function authorizeLibraryAccess(string $permission): void
    {
        $user = Auth::user();
        if (! $user || (! $user->hasRole('Owner') && ! $user->hasRole('Staff')) || ! $user->can($permission)) {
            abort(403, 'You do not have permission to access the Master Library.');
        }
    }

    protected function authorizeOwnerPublish(): void
    {
        $user = Auth::user();
        if (! $user || ! $user->hasRole('Owner') || ! $user->can('documents.publish')) {
            abort(403, 'Only the Owner can publish or reorganize Master Library documents.');
        }
    }
}
