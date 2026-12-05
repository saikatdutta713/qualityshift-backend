<?php

namespace App\Services;

use App\Models\ClientOrganization;
use App\Models\DocumentHeaderTemplate;
use App\Models\MasterDocument;
use Barryvdh\DomPDF\Facade\Pdf;

class DocumentRenderService
{
    /**
     * Render a MasterDocument to locked A4 PDF bytes (with optional client personalisation & watermark).
     */
    public function renderPdfBytes(
        MasterDocument $document,
        ?ClientOrganization $client = null,
        string $downloaderName = 'QualityShift Owner',
        bool $withWatermark = true
    ): string {
        $html = $this->renderFullHtml($document, $client, $downloaderName, $withWatermark);
        $orientation = $document->page_orientation === 'landscape' ? 'landscape' : 'portrait';

        return Pdf::loadHTML($html)
            ->setPaper('a4', $orientation)
            ->setOption('isHtml5ParserEnabled', true)
            ->setOption('isRemoteEnabled', false)
            ->output();
    }

    /**
     * Compose full printable/PDF A4 HTML combining header template, body HTML, footer strip, and watermark.
     */
    public function renderFullHtml(
        MasterDocument $document,
        ?ClientOrganization $client = null,
        string $downloaderName = 'QualityShift Owner',
        bool $withWatermark = true
    ): string {
        $headerTemplate = $document->headerTemplate
            ?? DocumentHeaderTemplate::where('is_default', true)->first();

        $vars = $this->buildPlaceholderMap($document, $client);

        $headerHtml = $headerTemplate ? $this->replacePlaceholders($headerTemplate->header_html, $vars) : '';
        $footerHtml = $headerTemplate ? $this->replacePlaceholders($headerTemplate->footer_html, $vars) : '';
        $bodyHtml = $this->replacePlaceholders((string) $document->content_html, $vars);

        $orientation = $document->page_orientation === 'landscape' ? 'landscape' : 'portrait';
        $clientLabel = e($vars['{{client.name}}']);
        $issuedDate = e($vars['{{issue.date}}']);
        $downloader = e($downloaderName);

        $watermarkBlock = $withWatermark
            ? "<div class=\"qs-watermark\">CONTROLLED COPY · {$clientLabel} · ISSUED {$issuedDate} · {$downloader}</div>"
            : '';

        return <<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>{$vars['{{doc.title}}']}</title>
<style>
  @page {
    size: A4 {$orientation};
    margin: 12mm 12mm 14mm 12mm;
  }
  * {
    box-sizing: border-box;
  }
  body {
    font-family: DejaVu Sans, Arial, Helvetica, sans-serif;
    font-size: 10.5px;
    line-height: 1.45;
    color: #0f172a;
    margin: 0;
    padding: 0;
  }
  h1, h2, h3, h4 {
    color: #0f172a;
    margin: 10px 0 4px 0;
    page-break-after: avoid;
  }
  h1 { font-size: 15px; }
  h2 { font-size: 13px; border-bottom: 1px solid #cbd5e1; padding-bottom: 2px; }
  h3 { font-size: 11.5px; }
  p { margin: 4px 0 6px 0; }
  table {
    width: 100%;
    border-collapse: collapse;
    margin: 8px 0 12px 0;
    page-break-inside: auto;
  }
  thead {
    display: table-header-group;
  }
  tr {
    page-break-inside: avoid;
  }
  th, td {
    border: 1px solid #334155;
    padding: 5px 6px;
    vertical-align: top;
    text-align: left;
    word-wrap: break-word;
  }
  th {
    background-color: #f1f5f9;
    font-weight: bold;
    font-size: 10px;
  }
  .doc-header-table {
    margin-top: 0;
    margin-bottom: 12px;
  }
  .doc-header-table td {
    border: 1px solid #1e293b;
    padding: 4px 6px;
    font-size: 10px;
  }
  .doc-header-company-title {
    font-size: 13px;
    font-weight: bold;
    text-align: center;
    letter-spacing: 0.3px;
  }
  .doc-header-doc-title {
    font-size: 11.5px;
    font-weight: bold;
    text-align: center;
  }
  .doc-header-meta-label {
    background-color: #f8fafc;
    font-weight: bold;
    color: #334155;
    width: 72px;
  }
  .doc-footer-table {
    margin-top: 14px;
    page-break-inside: avoid;
  }
  .doc-footer-table td {
    border: 1px solid #334155;
    padding: 5px 6px;
    font-size: 9.5px;
    text-align: center;
    width: 25%;
  }
  .text-center { text-align: center; }
  .qs-watermark {
    position: fixed;
    top: 46%;
    left: 5%;
    width: 90%;
    text-align: center;
    transform: rotate(-28deg);
    font-size: 15px;
    font-weight: bold;
    letter-spacing: 1px;
    color: rgba(15, 23, 42, 0.09);
    z-index: -1;
    pointer-events: none;
  }
</style>
</head>
<body>
  {$watermarkBlock}
  <div class="doc-header">{$headerHtml}</div>
  <div class="doc-content">{$bodyHtml}</div>
  <div class="doc-footer">{$footerHtml}</div>
</body>
</html>
HTML;
    }

    /**
     * Build placeholder substitutions from a ClientOrganization or clean sample preview values.
     *
     * @return array<string, string>
     */
    public function buildPlaceholderMap(MasterDocument $document, ?ClientOrganization $client = null): array
    {
        $prefix = $client?->doc_prefix ?: ($client?->code ?: 'QS');
        $rawCode = $document->doc_code ?: ('DOC/' . str_pad((string) $document->id, 2, '0', STR_PAD_LEFT));
        $docId = str_starts_with($rawCode, $prefix . '/') ? $rawCode : "{$prefix}/{$rawCode}";

        $logoHtml = $client?->logo
            ? '<img src="' . e($client->logo) . '" alt="Logo" style="max-height:46px;max-width:96px;" />'
            : '<div style="font-size:9px;font-weight:bold;color:#475569;text-align:center;">LOGO</div>';

        $today = now()->format('d.m.Y');

        return [
            '{{client.name}}' => e($client?->name ?? 'Sample Marine Exports Pvt Ltd'),
            '{{client.address}}' => e($client?->address ?? 'Plot 14, Seafood Industrial Estate, Kochi'),
            '{{logo}}' => $logoHtml,
            '{{doc.id}}' => e($docId),
            '{{doc.title}}' => e($document->title),
            '{{issue.no}}' => e($client?->default_issue_no ?? '01'),
            '{{rev.no}}' => e(str_pad((string) max(0, ($document->current_version ?? 1) - 1), 2, '0', STR_PAD_LEFT)),
            '{{issue.date}}' => $today,
            '{{rev.date}}' => ($document->current_version ?? 1) > 1 ? $today : 'Nil',
            '{{role.prepared}}' => e($client?->prepared_by_title ?? 'QA Executive'),
            '{{role.incharge}}' => e($client?->incharge_title ?? 'QA Manager'),
            '{{role.approved}}' => e($client?->approved_by_title ?? 'Production Head'),
            '{{role.director}}' => e($client?->director_title ?? 'Managing Director'),
        ];
    }

    protected function replacePlaceholders(string $html, array $vars): string
    {
        return str_replace(array_keys($vars), array_values($vars), $html);
    }
}
