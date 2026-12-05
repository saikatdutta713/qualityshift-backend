<?php

namespace App\Services;

use App\Models\DocumentHeaderTemplate;
use App\Models\MasterDocument;
use App\Models\MasterDocumentVersion;
use App\Models\MasterFolder;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Str;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory as SpreadsheetIOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\PageSetup;
use PhpOffice\PhpWord\Element\Image;
use PhpOffice\PhpWord\Element\ListItem;
use PhpOffice\PhpWord\Element\ListItemRun;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\Text;
use PhpOffice\PhpWord\Element\TextBreak;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\Element\Title;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use ZipArchive;

class DocumentImportService
{
    /**
     * Convert a single file (.docx, .xlsx, .xls, .html, .htm) into structured HTML + metadata.
     *
     * @return array{title: string, doc_type: string, page_orientation: string, content_html: string, source_format: string, warnings: array<int, string>}
     */
    public function convertFile(string $path, string $originalName): array
    {
        $ext = strtolower(pathinfo($originalName, PATHINFO_EXTENSION));

        return match ($ext) {
            'docx' => $this->importDocx($path, $originalName),
            'xlsx', 'xls' => $this->importXlsx($path, $originalName),
            'html', 'htm' => $this->importHtml($path, $originalName),
            default => throw new \InvalidArgumentException("Unsupported file format: .{$ext}"),
        };
    }

    /**
     * Import a .zip archive preserving folder hierarchy and converting all supported documents.
     *
     * @return array<int, MasterDocument>
     */
    public function importZip(
        string $zipPath,
        ?int $parentFolderId,
        int $userId,
        array $defaults = []
    ): array {
        $zip = new ZipArchive();
        if ($zip->open($zipPath) !== true) {
            throw new \RuntimeException('Unable to open ZIP archive.');
        }

        $tempDir = storage_path('app/tmp_import_' . Str::uuid());
        File::makeDirectory($tempDir, 0755, true);

        $createdDocs = [];
        $folderCache = ['' => $parentFolderId];

        try {
            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if (! $name || str_contains($name, '..') || str_starts_with($name, '__MACOSX')) {
                    continue;
                }
                $entries[] = $name;
            }
            sort($entries, SORT_NATURAL | SORT_FLAG_CASE);

            foreach ($entries as $entry) {
                $normalized = str_replace('\\', '/', trim($entry, '/'));
                if ($normalized === '') {
                    continue;
                }

                if (str_ends_with($entry, '/')) {
                    $this->ensureFolderHierarchy($normalized, $parentFolderId, $userId, $folderCache);
                    continue;
                }

                $ext = strtolower(pathinfo($normalized, PATHINFO_EXTENSION));
                if (! in_array($ext, ['docx', 'xlsx', 'xls', 'html', 'htm'], true)) {
                    continue;
                }

                $dirPath = dirname($normalized);
                $dirPath = $dirPath === '.' ? '' : $dirPath;
                $targetFolderId = $this->ensureFolderHierarchy($dirPath, $parentFolderId, $userId, $folderCache);

                $targetFile = $tempDir . DIRECTORY_SEPARATOR . basename($normalized);
                $contents = $zip->getFromName($entry);
                if ($contents === false) {
                    continue;
                }
                file_put_contents($targetFile, $contents);

                $converted = $this->convertFile($targetFile, basename($normalized));
                $createdDocs[] = $this->persistConvertedDocument(
                    $converted,
                    basename($normalized),
                    $targetFolderId,
                    $userId,
                    $defaults
                );
            }
        } finally {
            $zip->close();
            File::deleteDirectory($tempDir);
        }

        return $createdDocs;
    }

    public function persistConvertedDocument(
        array $converted,
        string $originalName,
        ?int $folderId,
        int $userId,
        array $defaults = []
    ): MasterDocument {
        $defaultHeaderId = $defaults['header_template_id']
            ?? DocumentHeaderTemplate::where('is_default', true)->value('id');

        $nextOrder = (MasterDocument::where('folder_id', $folderId)->max('sort_order') ?? 0) + 1;

        $doc = MasterDocument::create([
            'folder_id' => $folderId,
            'header_template_id' => $defaultHeaderId,
            'title' => $defaults['title'] ?? $converted['title'],
            'doc_code' => $defaults['doc_code'] ?? $this->guessDocCode($originalName),
            'doc_type' => $defaults['doc_type'] ?? $converted['doc_type'],
            'department' => $defaults['department'] ?? null,
            'standards' => $defaults['standards'] ?? [],
            'industries' => $defaults['industries'] ?? [],
            'page_orientation' => $converted['page_orientation'],
            'status' => 'draft',
            'current_version' => 1,
            'content_html' => $converted['content_html'],
            'source_filename' => $originalName,
            'source_format' => $converted['source_format'],
            'import_warnings' => $converted['warnings'],
            'sort_order' => $nextOrder,
            'created_by' => $userId,
            'updated_by' => $userId,
        ]);

        MasterDocumentVersion::create([
            'master_document_id' => $doc->id,
            'version_number' => 1,
            'content_html' => $doc->content_html,
            'change_note' => "Imported from {$originalName}",
            'status' => 'draft',
            'created_by' => $userId,
        ]);

        return $doc;
    }

    protected function ensureFolderHierarchy(
        string $relativeDir,
        ?int $rootFolderId,
        int $userId,
        array &$cache
    ): ?int {
        if ($relativeDir === '' || $relativeDir === '.') {
            return $rootFolderId;
        }
        if (isset($cache[$relativeDir])) {
            return $cache[$relativeDir];
        }

        $parts = array_values(array_filter(explode('/', $relativeDir)));
        $runningPath = '';
        $currentParentId = $rootFolderId;

        foreach ($parts as $part) {
            $runningPath = $runningPath === '' ? $part : "{$runningPath}/{$part}";
            if (isset($cache[$runningPath])) {
                $currentParentId = $cache[$runningPath];
                continue;
            }

            $existing = MasterFolder::where('parent_id', $currentParentId)
                ->where('name', $part)
                ->where('is_archived', false)
                ->first();

            if (! $existing) {
                $nextOrder = (MasterFolder::where('parent_id', $currentParentId)->max('sort_order') ?? 0) + 1;
                $existing = MasterFolder::create([
                    'parent_id' => $currentParentId,
                    'name' => $part,
                    'folder_type' => 'department',
                    'sort_order' => $nextOrder,
                    'created_by' => $userId,
                ]);
            }

            $cache[$runningPath] = $existing->id;
            $currentParentId = $existing->id;
        }

        return $currentParentId;
    }

    public function importDocx(string $path, string $originalName): array
    {
        $warnings = [];
        $orientation = 'portrait';
        $htmlParts = [];

        $phpWord = WordIOFactory::load($path);

        foreach ($phpWord->getSections() as $section) {
            $style = $section->getStyle();
            if ($style && method_exists($style, 'getOrientation')) {
                if (strtolower((string) $style->getOrientation()) === 'landscape') {
                    $orientation = 'landscape';
                }
            }

            foreach ($section->getElements() as $element) {
                $htmlParts[] = $this->renderWordElement($element, $warnings);
            }
        }

        $body = trim(implode("\n", array_filter($htmlParts)));
        if ($body === '') {
            $warnings[] = 'No readable text or tables were extracted from this DOCX file.';
            $body = '<p><em>Empty document — edit content here.</em></p>';
        }

        $title = $this->cleanTitleFromFilename($originalName);
        $docType = $this->guessDocType($originalName, $body);

        return [
            'title' => $title,
            'doc_type' => $docType,
            'page_orientation' => $orientation,
            'content_html' => $body,
            'source_format' => 'docx',
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    protected function renderWordElement(object $element, array &$warnings): string
    {
        if ($element instanceof Title) {
            $depth = max(1, min(4, (int) $element->getDepth()));
            $text = $element->getText();
            $textStr = is_string($text) ? e($text) : $this->renderWordElement($text, $warnings);
            return "<h{$depth}>{$textStr}</h{$depth}>";
        }

        if ($element instanceof Text) {
            $text = e($element->getText());
            $font = $element->getFontStyle();
            if (is_object($font)) {
                if ($font->isBold()) {
                    $text = "<strong>{$text}</strong>";
                }
                if ($font->isItalic()) {
                    $text = "<em>{$text}</em>";
                }
            }
            return $text;
        }

        if ($element instanceof TextRun) {
            $inner = '';
            foreach ($element->getElements() as $child) {
                $inner .= $this->renderWordElement($child, $warnings);
            }
            return trim($inner) === '' ? '' : "<p>{$inner}</p>";
        }

        if ($element instanceof TextBreak) {
            return '<br />';
        }

        if ($element instanceof ListItem) {
            $textObj = $element->getTextObject();
            $content = $textObj ? $this->renderWordElement($textObj, $warnings) : '';
            return "<p>&bull; {$content}</p>";
        }

        if ($element instanceof ListItemRun) {
            $inner = '';
            foreach ($element->getElements() as $child) {
                $inner .= $this->renderWordElement($child, $warnings);
            }
            return "<p>&bull; {$inner}</p>";
        }

        if ($element instanceof Image) {
            $source = $element->getSource();
            $ext = strtolower(pathinfo((string) $source, PATHINFO_EXTENSION));
            if (in_array($ext, ['wmf', 'emf'], true)) {
                $warnings[] = 'Legacy WMF/EMF image detected; re-upload logo/image as PNG or JPG if missing.';
                return '';
            }
            $binary = $element->getImageStringData(true);
            if (! $binary) {
                $warnings[] = 'An embedded image could not be extracted.';
                return '';
            }
            $mime = $element->getImageType() ?: 'image/png';
            return "<p><img src=\"data:{$mime};base64,{$binary}\" alt=\"Imported Image\" style=\"max-width:100%;height:auto;\" /></p>";
        }

        if ($element instanceof Table) {
            $rowsHtml = [];
            $maxCols = 0;

            foreach ($element->getRows() as $row) {
                $cells = $row->getCells();
                $maxCols = max($maxCols, count($cells));
                $cellsHtml = [];
                foreach ($cells as $cell) {
                    $cellStyle = $cell->getStyle();
                    $gridSpan = $cellStyle && method_exists($cellStyle, 'getGridSpan')
                        ? (int) ($cellStyle->getGridSpan() ?: 1)
                        : 1;
                    $colspanAttr = $gridSpan > 1 ? " colspan=\"{$gridSpan}\"" : '';

                    $cellInner = [];
                    foreach ($cell->getElements() as $cellEl) {
                        $cellInner[] = $this->renderWordElement($cellEl, $warnings);
                    }
                    $joined = trim(implode(' ', array_filter($cellInner)));
                    $cellsHtml[] = "<td{$colspanAttr}>{$joined}</td>";
                }
                $rowsHtml[] = '<tr>' . implode('', $cellsHtml) . '</tr>';
            }

            if ($maxCols > 8) {
                $warnings[] = "Wide table detected ({$maxCols} columns); verify Landscape A4 layout in preview.";
            }

            return '<table class="doc-table">' . implode("\n", $rowsHtml) . '</table>';
        }

        return '';
    }

    public function importXlsx(string $path, string $originalName): array
    {
        $warnings = [];
        $spreadsheet = SpreadsheetIOFactory::load($path);
        $sheet = $spreadsheet->getActiveSheet();

        $orientation = $sheet->getPageSetup()->getOrientation() === PageSetup::ORIENTATION_LANDSCAPE
            ? 'landscape'
            : 'portrait';

        $highestRow = min(200, (int) $sheet->getHighestDataRow());
        $highestColStr = $sheet->getHighestDataColumn();
        $highestCol = min(26, Coordinate::columnIndexFromString($highestColStr));

        if ($highestCol > 6) {
            $orientation = 'landscape';
        }
        if ($highestCol > 12) {
            $warnings[] = "Spreadsheet has {$highestCol} columns; check column fit on Landscape A4.";
        }

        $mergeSkip = [];
        $mergeSpans = [];
        foreach ($sheet->getMergeCells() as $range) {
            [$start, $end] = Coordinate::splitRange($range)[0];
            [$startColStr, $startRow] = Coordinate::coordinateFromString($start);
            [$endColStr, $endRow] = Coordinate::coordinateFromString($end);
            $startCol = Coordinate::columnIndexFromString($startColStr);
            $endCol = Coordinate::columnIndexFromString($endColStr);

            $mergeSpans["{$startRow}:{$startCol}"] = [
                'colspan' => $endCol - $startCol + 1,
                'rowspan' => $endRow - $startRow + 1,
            ];

            for ($r = $startRow; $r <= $endRow; $r++) {
                for ($c = $startCol; $c <= $endCol; $c++) {
                    if ($r !== $startRow || $c !== $startCol) {
                        $mergeSkip["{$r}:{$c}"] = true;
                    }
                }
            }
        }

        $rowsHtml = [];
        for ($r = 1; $r <= $highestRow; $r++) {
            $cellsHtml = [];
            for ($c = 1; $c <= $highestCol; $c++) {
                if (isset($mergeSkip["{$r}:{$c}"])) {
                    continue;
                }
                $coord = Coordinate::stringFromColumnIndex($c) . $r;
                $val = $sheet->getCell($coord)->getFormattedValue();
                $span = $mergeSpans["{$r}:{$c}"] ?? null;
                $attrs = '';
                if ($span) {
                    if ($span['colspan'] > 1) {
                        $attrs .= " colspan=\"{$span['colspan']}\"";
                    }
                    if ($span['rowspan'] > 1) {
                        $attrs .= " rowspan=\"{$span['rowspan']}\"";
                    }
                }
                $tag = $r === 1 ? 'th' : 'td';
                $cellsHtml[] = "<{$tag}{$attrs}>" . e((string) $val) . "</{$tag}>";
            }
            $rowsHtml[] = '<tr>' . implode('', $cellsHtml) . '</tr>';
        }

        $tableHtml = '<table class="doc-table doc-record-table">' . implode("\n", $rowsHtml) . '</table>';

        if ($highestRow === 0 || $highestCol === 0) {
            $warnings[] = 'Spreadsheet appears empty.';
        }

        return [
            'title' => $this->cleanTitleFromFilename($originalName),
            'doc_type' => 'record',
            'page_orientation' => $orientation,
            'content_html' => $tableHtml,
            'source_format' => 'xlsx',
            'warnings' => $warnings,
        ];
    }

    public function importHtml(string $path, string $originalName): array
    {
        $raw = file_get_contents($path) ?: '';
        $warnings = [];
        $orientation = str_contains(strtolower($raw), 'landscape') ? 'landscape' : 'portrait';

        $body = $raw;
        if (preg_match('/<article[^>]*>(.*?)<\/article>/is', $raw, $m)) {
            $body = $m[1];
        } elseif (preg_match('/<body[^>]*>(.*?)<\/body>/is', $raw, $m)) {
            $body = $m[1];
        }

        // Remove standalone preview toolbars & scripts
        $body = preg_replace('/<script\b[^>]*>.*?<\/script>/is', '', $body) ?? $body;
        $body = preg_replace('/<div[^>]*class=["\'][^"\']*no-print[^"\']*["\'][^>]*>.*?<\/div>/is', '', $body) ?? $body;

        if (preg_match('/src=["\'](?!data:)([^"\']+)["\']/i', $body)) {
            $warnings[] = 'External image path detected; replace with {{logo}} or upload inline image.';
        }

        return [
            'title' => $this->cleanTitleFromFilename($originalName),
            'doc_type' => $this->guessDocType($originalName, $body),
            'page_orientation' => $orientation,
            'content_html' => trim($body),
            'source_format' => 'html',
            'warnings' => $warnings,
        ];
    }

    protected function cleanTitleFromFilename(string $filename): string
    {
        $base = pathinfo($filename, PATHINFO_FILENAME);
        $base = preg_replace('/^\d+[\.\-\s_]+/', '', $base) ?: $base;
        $base = str_replace(['_', '-'], ' ', $base);
        return Str::title(trim(preg_replace('/\s+/', ' ', $base) ?: $filename));
    }

    protected function guessDocCode(string $filename): ?string
    {
        $base = strtoupper(pathinfo($filename, PATHINFO_FILENAME));
        if (preg_match('/^([A-Z]{2,6}[\-_]\d{1,3})/', $base, $m)) {
            return str_replace(['-', '_'], '/', $m[1]);
        }
        return null;
    }

    protected function guessDocType(string $filename, string $html): string
    {
        $lower = strtolower($filename);
        if (str_contains($lower, 'record') || str_contains($lower, 'register') || str_contains($lower, 'checklist') || str_contains($lower, 'calendar') || str_contains($lower, 'assessment')) {
            return 'record';
        }
        if (str_contains($lower, 'sop') || str_contains($lower, 'procedure')) {
            return 'sop';
        }
        $tableCount = substr_count(strtolower($html), '<table');
        $pCount = substr_count(strtolower($html), '<p');
        return $tableCount > 0 && $pCount < 3 ? 'record' : 'sop';
    }
}
