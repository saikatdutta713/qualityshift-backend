<?php

namespace Database\Seeders;

use App\Models\DocumentHeaderTemplate;
use App\Models\MasterDocument;
use App\Models\MasterDocumentVersion;
use App\Models\MasterFolder;
use App\Models\User;
use Illuminate\Database\Seeder;

class MasterLibrarySeeder extends Seeder
{
    public function run(): void
    {
        $ownerId = User::role('Owner')->value('id');

        $headerHtml = <<<'HTML'
<table class="doc-header-table">
  <tr>
    <td rowspan="4" style="width: 110px; text-align: center; vertical-align: middle;">{{logo}}</td>
    <td colspan="7"><div class="doc-header-company-title">{{client.name}}</div><div style="text-align:center;font-size:9px;color:#475569;">{{client.address}}</div></td>
  </tr>
  <tr>
    <td colspan="7"><div class="doc-header-doc-title">{{doc.title}}</div></td>
  </tr>
  <tr>
    <td class="doc-header-meta-label">Doc. Id</td>
    <td colspan="6" style="font-weight: bold;">{{doc.id}}</td>
  </tr>
  <tr>
    <td class="doc-header-meta-label">Issue No.</td>
    <td class="text-center">{{issue.no}}</td>
    <td class="doc-header-meta-label">Issue Date</td>
    <td class="text-center">{{issue.date}}</td>
    <td class="doc-header-meta-label">Rev. No.</td>
    <td class="text-center">{{rev.no}}</td>
    <td class="text-center">Rev. Date: {{rev.date}}</td>
  </tr>
</table>
HTML;

        $footerHtml = <<<'HTML'
<table class="doc-footer-table">
  <tr>
    <td><strong>Prepared by</strong><br />{{role.prepared}}</td>
    <td><strong>In-charge</strong><br />{{role.incharge}}</td>
    <td><strong>Approved by</strong><br />{{role.approved}}</td>
    <td><strong>Director</strong><br />{{role.director}}</td>
  </tr>
</table>
HTML;

        $defaultTemplate = DocumentHeaderTemplate::firstOrCreate(
            ['name' => 'QualityShift Standard Controlled Header & Footer'],
            [
                'standard_name' => 'BRCGS Food Safety',
                'header_html' => $headerHtml,
                'footer_html' => $footerHtml,
                'is_default' => true,
                'created_by' => $ownerId,
            ]
        );

        // Seed base folder hierarchy: Standard -> Industry -> Section
        $brcgs = MasterFolder::firstOrCreate(
            ['parent_id' => null, 'name' => 'BRCGS Food Safety'],
            ['folder_type' => 'standard', 'sort_order' => 1, 'created_by' => $ownerId]
        );
        MasterFolder::firstOrCreate(
            ['parent_id' => null, 'name' => 'FSSC 22000'],
            ['folder_type' => 'standard', 'sort_order' => 2, 'created_by' => $ownerId]
        );
        MasterFolder::firstOrCreate(
            ['parent_id' => null, 'name' => 'ASC Farm'],
            ['folder_type' => 'standard', 'sort_order' => 3, 'created_by' => $ownerId]
        );
        MasterFolder::firstOrCreate(
            ['parent_id' => null, 'name' => 'BAP'],
            ['folder_type' => 'standard', 'sort_order' => 4, 'created_by' => $ownerId]
        );

        $fish = MasterFolder::firstOrCreate(
            ['parent_id' => $brcgs->id, 'name' => 'Fish & Seafood'],
            ['folder_type' => 'industry', 'sort_order' => 1, 'created_by' => $ownerId]
        );
        MasterFolder::firstOrCreate(
            ['parent_id' => $brcgs->id, 'name' => 'Dairy'],
            ['folder_type' => 'industry', 'sort_order' => 2, 'created_by' => $ownerId]
        );

        $hrFolder = MasterFolder::firstOrCreate(
            ['parent_id' => $fish->id, 'name' => '01. HR'],
            ['folder_type' => 'department', 'sort_order' => 1, 'created_by' => $ownerId]
        );
        $qaFolder = MasterFolder::firstOrCreate(
            ['parent_id' => $fish->id, 'name' => '02. QA'],
            ['folder_type' => 'department', 'sort_order' => 2, 'created_by' => $ownerId]
        );
        $maintFolder = MasterFolder::firstOrCreate(
            ['parent_id' => $fish->id, 'name' => '03. Maintenance'],
            ['folder_type' => 'department', 'sort_order' => 3, 'created_by' => $ownerId]
        );

        if (MasterDocument::count() > 0) {
            return;
        }

        $sampleDocs = [
            [
                'folder_id' => $maintFolder->id,
                'title' => 'Procedure for Maintenance',
                'doc_code' => 'MNT/SOP/01',
                'doc_type' => 'sop',
                'department' => 'Maintenance',
                'standards' => ['BRCGS Food Safety', 'FSSC 22000'],
                'industries' => ['Fish & Seafood', 'Dairy'],
                'page_orientation' => 'portrait',
                'status' => 'issued',
                'sort_order' => 1,
                'content_html' => <<<'HTML'
<h2>1. Purpose</h2>
<p>This procedure establishes a preventive and breakdown maintenance system for processing machinery, utilities, and cold chain equipment at <strong>{{client.name}}</strong> to prevent food safety hazards and foreign body contamination.</p>
<h2>2. Scope &amp; Responsibility</h2>
<p>Applicable to all processing halls, chillers, freezers, and utility rooms at {{client.address}}. Overall compliance is overseen by <strong>{{role.incharge}}</strong> with final approval from <strong>{{role.director}}</strong>.</p>
<h2>3. Procedure Steps</h2>
<table>
  <thead>
    <tr>
      <th style="width: 10%;">Step</th>
      <th style="width: 35%;">Activity</th>
      <th style="width: 35%;">Control &amp; Hygiene Measure</th>
      <th style="width: 20%;">Responsibility</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td>3.1</td>
      <td>Annual &amp; Monthly Preventive Maintenance Schedule</td>
      <td>Maintain master equipment list; use food-grade lubricants (H1) on all food-contact zones.</td>
      <td>Maintenance Engineer</td>
    </tr>
    <tr>
      <td>3.2</td>
      <td>Post-Maintenance Clearance</td>
      <td>Tool count reconciliation, cleaning/sanitation sign-off before line restart.</td>
      <td>{{role.incharge}}</td>
    </tr>
    <tr>
      <td>3.3</td>
      <td>Temporary Repairs</td>
      <td>Permitted only in emergencies with QA log entry and permanent fix within 48 hours.</td>
      <td>Production &amp; QA</td>
    </tr>
  </tbody>
</table>
HTML,
            ],
            [
                'folder_id' => $maintFolder->id,
                'title' => 'Preventive Maintenance Record',
                'doc_code' => 'MNT/REC/02',
                'doc_type' => 'record',
                'department' => 'Maintenance',
                'standards' => ['BRCGS Food Safety', 'FSSC 22000'],
                'industries' => ['Fish & Seafood'],
                'page_orientation' => 'landscape',
                'status' => 'issued',
                'sort_order' => 2,
                'content_html' => <<<'HTML'
<p><strong>Facility:</strong> {{client.name}} &nbsp;|&nbsp; <strong>Month / Year:</strong> _________________________</p>
<table class="doc-record-table">
  <thead>
    <tr>
      <th style="width: 6%;">Sl.</th>
      <th style="width: 18%;">Equipment Name &amp; ID</th>
      <th style="width: 14%;">Location / Line</th>
      <th style="width: 10%;">Frequency</th>
      <th style="width: 24%;">Checklist / Work Carried Out</th>
      <th style="width: 10%;">Done Date</th>
      <th style="width: 9%;">H1 Lube Used?</th>
      <th style="width: 9%;">QA Sign</th>
    </tr>
  </thead>
  <tbody>
    <tr><td>1</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
    <tr><td>2</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
    <tr><td>3</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
    <tr><td>4</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
    <tr><td>5</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
    <tr><td>6</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td><td>&nbsp;</td></tr>
  </tbody>
</table>
HTML,
            ],
            [
                'folder_id' => $qaFolder->id,
                'title' => 'Procedure for Non Conformity Control',
                'doc_code' => 'QA/PNCC/17',
                'doc_type' => 'sop',
                'department' => 'Quality Assurance (QA)',
                'standards' => ['BRCGS Food Safety', 'ASC Farm'],
                'industries' => ['Fish & Seafood'],
                'page_orientation' => 'portrait',
                'status' => 'issued',
                'sort_order' => 1,
                'content_html' => <<<'HTML'
<h2>1. Purpose</h2>
<p>To ensure all non-conforming raw materials, in-process lots, and finished products at <strong>{{client.name}}</strong> are identified, segregated, evaluated, and disposed of safely so unintended release never occurs.</p>
<h2>2. Segregation &amp; Hold Protocol</h2>
<table>
  <thead>
    <tr>
      <th style="width: 22%;">Stage</th>
      <th style="width: 48%;">Action Required</th>
      <th style="width: 30%;">Owner</th>
    </tr>
  </thead>
  <tbody>
    <tr>
      <td>Identification &amp; Tagging</td>
      <td>Apply red HOLD tag immediately with lot code, quantity, and reason.</td>
      <td>QA Executive</td>
    </tr>
    <tr>
      <td>Root Cause &amp; Disposition</td>
      <td>Investigate root cause and decide Rework, Downgrade, Return, or Destruction.</td>
      <td>{{role.incharge}}</td>
    </tr>
    <tr>
      <td>Release / Destruction Approval</td>
      <td>Final verification sign-off before any lot leaves the quarantine zone.</td>
      <td>{{role.director}}</td>
    </tr>
  </tbody>
</table>
HTML,
            ],
        ];

        foreach ($sampleDocs as $docData) {
            $doc = MasterDocument::create([
                ...$docData,
                'header_template_id' => $defaultTemplate->id,
                'current_version' => 1,
                'source_format' => 'manual',
                'created_by' => $ownerId,
                'updated_by' => $ownerId,
                'published_by' => $ownerId,
                'published_at' => now(),
            ]);

            MasterDocumentVersion::create([
                'master_document_id' => $doc->id,
                'version_number' => 1,
                'content_html' => $doc->content_html,
                'change_note' => 'Initial master template seeded for layout & PDF validation',
                'status' => 'published',
                'created_by' => $ownerId,
                'reviewed_by' => $ownerId,
                'reviewed_at' => now(),
            ]);
        }

        // Keep $hrFolder referenced so lint/unused warnings don't arise
        unset($hrFolder);
    }
}
