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

        $standardHeaderHtml = <<<'HTML'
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

        $standardFooterHtml = <<<'HTML'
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
                'header_html' => $standardHeaderHtml,
                'footer_html' => $standardFooterHtml,
                'is_default' => true,
                'created_by' => $ownerId,
            ]
        );

        $smetaHeaderHtml = <<<'HTML'
<table class="swme-header-table">
  <tr>
    <td rowspan="4" class="swme-logo-cell">{{logo}}</td>
    <td rowspan="4" class="swme-company-cell">
      <div class="swme-company-title">{{client.name}}</div>
      <div class="swme-company-address">{{client.address}}</div>
    </td>
    <td colspan="4" class="swme-title-cell">
      <div class="swme-doc-title">{{doc.title}}</div>
    </td>
  </tr>
  <tr>
    <td class="swme-meta-label">Doc. ID:</td>
    <td colspan="3" class="swme-meta-val">{{doc.id}}</td>
  </tr>
  <tr>
    <td class="swme-meta-label">Issue No.:</td>
    <td class="swme-meta-val">{{issue.no}}</td>
    <td class="swme-meta-label">Rev. No.:</td>
    <td class="swme-meta-val">{{rev.no}}</td>
  </tr>
  <tr>
    <td class="swme-meta-label">Issue Date:</td>
    <td class="swme-meta-val">{{issue.date}}</td>
    <td class="swme-meta-label">Rev. Date:</td>
    <td class="swme-meta-val">{{rev.date}}</td>
  </tr>
</table>
HTML;

        $smetaTemplate = DocumentHeaderTemplate::firstOrCreate(
            ['name' => 'SMETA Corporate Masthead Header & Footer'],
            [
                'standard_name' => 'SMETA / Social',
                'header_html' => $smetaHeaderHtml,
                'footer_html' => $standardFooterHtml,
                'is_default' => false,
                'created_by' => $ownerId,
            ]
        );

        // Seed Standard -> Industry -> Department folder tree
        $brcgs = MasterFolder::firstOrCreate(
            ['parent_id' => null, 'name' => 'BRCGS Food Safety'],
            ['folder_type' => 'standard', 'sort_order' => 1, 'created_by' => $ownerId]
        );
        $fssc = MasterFolder::firstOrCreate(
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
        $smeta = MasterFolder::firstOrCreate(
            ['parent_id' => null, 'name' => 'SMETA / Social'],
            ['folder_type' => 'standard', 'sort_order' => 5, 'created_by' => $ownerId]
        );

        $fish = MasterFolder::firstOrCreate(
            ['parent_id' => $brcgs->id, 'name' => 'Fish & Seafood'],
            ['folder_type' => 'industry', 'sort_order' => 1, 'created_by' => $ownerId]
        );
        MasterFolder::firstOrCreate(
            ['parent_id' => $brcgs->id, 'name' => 'Dairy'],
            ['folder_type' => 'industry', 'sort_order' => 2, 'created_by' => $ownerId]
        );
        $mfg = MasterFolder::firstOrCreate(
            ['parent_id' => $fssc->id, 'name' => 'General Manufacturing'],
            ['folder_type' => 'industry', 'sort_order' => 1, 'created_by' => $ownerId]
        );
        $socialCommon = MasterFolder::firstOrCreate(
            ['parent_id' => $smeta->id, 'name' => 'Workplace Policies'],
            ['folder_type' => 'industry', 'sort_order' => 1, 'created_by' => $ownerId]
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
        $mrFolder = MasterFolder::firstOrCreate(
            ['parent_id' => $mfg->id, 'name' => '01. MR'],
            ['folder_type' => 'department', 'sort_order' => 1, 'created_by' => $ownerId]
        );
        $socialFolder = MasterFolder::firstOrCreate(
            ['parent_id' => $socialCommon->id, 'name' => '04. Social'],
            ['folder_type' => 'department', 'sort_order' => 1, 'created_by' => $ownerId]
        );

        $loadFixture = static function (string $filename): string {
            $path = __DIR__ . DIRECTORY_SEPARATOR . 'templates' . DIRECTORY_SEPARATOR . $filename;
            return file_exists($path) ? (string) file_get_contents($path) : '';
        };

        $seedDocs = [
            // Existing Maintenance Starter Docs
            [
                'folder_id' => $maintFolder->id,
                'header_template_id' => $defaultTemplate->id,
                'title' => 'Procedure for Maintenance',
                'doc_code' => 'MNT/SOP/01',
                'doc_type' => 'sop',
                'department' => 'Maintenance',
                'standards' => ['BRCGS Food Safety', 'FSSC 22000'],
                'industries' => ['Fish & Seafood', 'Dairy'],
                'page_orientation' => 'portrait',
                'status' => 'issued',
                'sort_order' => 1,
                'source_format' => 'manual',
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
                'header_template_id' => $defaultTemplate->id,
                'title' => 'Preventive Maintenance Record',
                'doc_code' => 'MNT/REC/02',
                'doc_type' => 'record',
                'department' => 'Maintenance',
                'standards' => ['BRCGS Food Safety', 'FSSC 22000'],
                'industries' => ['Fish & Seafood'],
                'page_orientation' => 'landscape',
                'status' => 'issued',
                'sort_order' => 2,
                'source_format' => 'manual',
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
            // 8 Templates imported from DocumentTemplates/index.html
            [
                'folder_id' => $mrFolder->id,
                'header_template_id' => $defaultTemplate->id,
                'title' => 'Business Risk Assessment',
                'doc_code' => 'MR/BRA/27',
                'doc_type' => 'record',
                'department' => 'Management Review (MR)',
                'standards' => ['FSSC 22000'],
                'industries' => ['General Manufacturing'],
                'page_orientation' => 'landscape',
                'status' => 'issued',
                'sort_order' => 1,
                'source_filename' => '01. MR/27. Risk Assessment (General Manufacturing, FSSC).docx',
                'source_format' => 'docx',
                'content_html' => $loadFixture('mr-27-risk-assessment.html'),
            ],
            [
                'folder_id' => $qaFolder->id,
                'header_template_id' => $defaultTemplate->id,
                'title' => 'Procedure for Non Conformity Control [BRCGS & ASC]',
                'doc_code' => 'QA/PNCC/17-ASC',
                'doc_type' => 'sop',
                'department' => 'Quality Assurance (QA)',
                'standards' => ['BRCGS Food Safety', 'ASC Farm'],
                'industries' => ['Fish & Seafood'],
                'page_orientation' => 'portrait',
                'status' => 'issued',
                'sort_order' => 1,
                'source_filename' => '02. QA/17. Proceduee for Non Conformity Control - [Seafood, BRCGS ,ASC].docx',
                'source_format' => 'docx',
                'content_html' => $loadFixture('qa-17-pnc-brcgs-asc.html'),
            ],
            [
                'folder_id' => $qaFolder->id,
                'header_template_id' => $defaultTemplate->id,
                'title' => 'Procedure for Non Conformity Control [BRCGS]',
                'doc_code' => 'QA/PNCC/17',
                'doc_type' => 'sop',
                'department' => 'Quality Assurance (QA)',
                'standards' => ['BRCGS Food Safety'],
                'industries' => ['Fish & Seafood'],
                'page_orientation' => 'portrait',
                'status' => 'issued',
                'sort_order' => 2,
                'source_filename' => '02. QA/17. Proceduee for Non Conformity Control - [Seafood, BRCGS].docx',
                'source_format' => 'docx',
                'content_html' => $loadFixture('qa-17-pnc-brcgs.html'),
            ],
            [
                'folder_id' => $hrFolder->id,
                'header_template_id' => $defaultTemplate->id,
                'title' => 'Procedure for HR (Standard Operating Procedure)',
                'doc_code' => 'HR/PHR/01',
                'doc_type' => 'sop',
                'department' => 'Human Resources (HR)',
                'standards' => ['BRCGS Food Safety', 'FSSC 22000'],
                'industries' => ['General Manufacturing', 'Fish & Seafood'],
                'page_orientation' => 'portrait',
                'status' => 'issued',
                'sort_order' => 1,
                'source_filename' => '03. HR/01. SOP HR Procedure (Common, Common).doc',
                'source_format' => 'doc',
                'content_html' => $loadFixture('hr-01-sop-procedure.html'),
            ],
            [
                'folder_id' => $hrFolder->id,
                'header_template_id' => $defaultTemplate->id,
                'title' => 'Legal Compliance Calendar',
                'doc_code' => 'HR/LCC/11',
                'doc_type' => 'record',
                'department' => 'Human Resources (HR)',
                'standards' => ['BRCGS Food Safety', 'FSSC 22000'],
                'industries' => ['General Manufacturing', 'Fish & Seafood'],
                'page_orientation' => 'landscape',
                'status' => 'issued',
                'sort_order' => 2,
                'source_filename' => '03. HR/11. Legal Compliance Calendar (Common, Common).docx',
                'source_format' => 'docx',
                'content_html' => $loadFixture('hr-11-legal-compliance.html'),
            ],
            [
                'folder_id' => $hrFolder->id,
                'header_template_id' => $defaultTemplate->id,
                'title' => 'Emergency Management Team & Services Directory',
                'doc_code' => 'HR/EMT/12',
                'doc_type' => 'record',
                'department' => 'Human Resources (HR)',
                'standards' => ['BRCGS Food Safety', 'FSSC 22000'],
                'industries' => ['General Manufacturing', 'Fish & Seafood'],
                'page_orientation' => 'landscape',
                'status' => 'issued',
                'sort_order' => 3,
                'source_filename' => '03. HR/12. Emergency Management Team (Common, Common).docx',
                'source_format' => 'docx',
                'content_html' => $loadFixture('hr-12-emergency-management.html'),
            ],
            [
                'folder_id' => $socialFolder->id,
                'header_template_id' => $smetaTemplate->id,
                'title' => 'Grievance & Suggestion Procedure Notice',
                'doc_code' => 'SA/GSP/08',
                'doc_type' => 'sop',
                'department' => 'Social Accountability',
                'standards' => ['SMETA / Social'],
                'industries' => ['General Manufacturing', 'Fish & Seafood'],
                'page_orientation' => 'portrait',
                'status' => 'issued',
                'sort_order' => 1,
                'source_filename' => '04. Social/08. Grievance & Suggestion Procedure (Common, SMETA).docx',
                'source_format' => 'docx',
                'content_html' => $loadFixture('social-08-grievance-suggestion.html'),
            ],
            [
                'folder_id' => $socialFolder->id,
                'header_template_id' => $smetaTemplate->id,
                'title' => 'Procedure for Disciplinary Action',
                'doc_code' => 'SA/PDA/09',
                'doc_type' => 'sop',
                'department' => 'Social Accountability',
                'standards' => ['SMETA / Social'],
                'industries' => ['General Manufacturing', 'Fish & Seafood'],
                'page_orientation' => 'portrait',
                'status' => 'issued',
                'sort_order' => 2,
                'source_filename' => '04. Social/09. Procedure for Disciplinary Action (Common, SMETA).docx',
                'source_format' => 'docx',
                'content_html' => $loadFixture('social-09-disciplinary-action.html'),
            ],
        ];

        foreach ($seedDocs as $docData) {
            $doc = MasterDocument::updateOrCreate(
                ['doc_code' => $docData['doc_code']],
                [
                    ...$docData,
                    'current_version' => 1,
                    'created_by' => $ownerId,
                    'updated_by' => $ownerId,
                    'published_by' => $ownerId,
                    'published_at' => now(),
                ]
            );

            if ($doc->versions()->count() === 0) {
                MasterDocumentVersion::create([
                    'master_document_id' => $doc->id,
                    'version_number' => 1,
                    'content_html' => $doc->content_html,
                    'change_note' => 'Imported QualityShift reference template into Master Library',
                    'status' => 'published',
                    'created_by' => $ownerId,
                    'reviewed_by' => $ownerId,
                    'reviewed_at' => now(),
                ]);
            }
        }
    }
}
