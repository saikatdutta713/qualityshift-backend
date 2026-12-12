<?php

namespace Tests\Feature;

use App\Models\ClientOrganization;
use App\Models\MasterDocument;
use App\Models\MasterFolder;
use App\Models\User;
use Database\Seeders\CatalogItemSeeder;
use Database\Seeders\MasterLibrarySeeder;
use Database\Seeders\RoleAndPermissionSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Laravel\Sanctum\Sanctum;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PhpOffice\PhpWord\IOFactory as WordIOFactory;
use PhpOffice\PhpWord\PhpWord;
use Tests\TestCase;
use ZipArchive;

class MasterLibraryTest extends TestCase
{
    use RefreshDatabase;

    protected User $owner;
    protected User $staff;
    protected User $clientUser;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(RoleAndPermissionSeeder::class);
        $this->seed(CatalogItemSeeder::class);
        $this->seed(MasterLibrarySeeder::class);

        $this->owner = User::where('email', 'owner@qualityshift.test')->first();

        $this->staff = User::factory()->create(['status' => 'active']);
        $this->staff->assignRole('Staff');

        $clientOrg = ClientOrganization::create([
            'name' => 'Snow World Marine Exports',
            'code' => 'SWME-01',
            'doc_prefix' => 'SWME',
            'address' => 'Aroor Industrial Estate, Kerala',
            'incharge_title' => 'QA Lead',
            'director_title' => 'Managing Director',
            'status' => 'active',
        ]);

        $this->clientUser = User::factory()->create([
            'status' => 'active',
            'client_organization_id' => $clientOrg->id,
        ]);
        $this->clientUser->assignRole('Client');
    }

    public function test_three_document_layout_and_locked_pdf_spike(): void
    {
        $docs = MasterDocument::all();
        $this->assertCount(10, $docs);

        $clientOrg = ClientOrganization::where('code', 'SWME-01')->first();

        foreach ($docs as $doc) {
            $res = $this->actingAs($this->owner, 'web')
                ->get("/api/v1/master-library/documents/{$doc->id}/pdf?client_id={$clientOrg->id}&watermark=1");

            $res->assertStatus(200);
            $this->assertEquals('application/pdf', $res->headers->get('Content-Type'));
            $this->assertStringStartsWith('%PDF-', $res->getContent());
        }
    }

    public function test_bulk_import_docx_xlsx_and_zip_preserves_folders_and_converts_content(): void
    {
        $tmpDir = sys_get_temp_dir();

        // Create a real .docx file
        $docxPath = $tmpDir . DIRECTORY_SEPARATOR . '01_Sample_SOP.docx';
        $phpWord = new PhpWord();
        $section = $phpWord->addSection();
        $section->addText('Snow World Marine Exports Hygiene SOP');
        $table = $section->addTable();
        $table->addRow();
        $table->addCell(2000)->addText('Step');
        $table->addCell(4000)->addText('Control');
        WordIOFactory::createWriter($phpWord, 'Word2007')->save($docxPath);

        // Create a real .xlsx file
        $xlsxPath = $tmpDir . DIRECTORY_SEPARATOR . '02_Daily_Checklist.xlsx';
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setCellValue('A1', 'Date');
        $sheet->setCellValue('B1', 'Area');
        $sheet->setCellValue('C1', 'Status');
        (new Xlsx($spreadsheet))->save($xlsxPath);

        // Bundle both inside a .zip with a nested folder
        $zipPath = $tmpDir . DIRECTORY_SEPARATOR . 'master_bundle.zip';
        $zip = new ZipArchive();
        $zip->open($zipPath, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFile($docxPath, 'Hygiene/01_Sample_SOP.docx');
        $zip->addFile($xlsxPath, 'Hygiene/02_Daily_Checklist.xlsx');
        $zip->close();

        $uploadedZip = new UploadedFile($zipPath, 'master_bundle.zip', 'application/zip', null, true);

        $response = $this->actingAs($this->owner, 'web')
            ->post('/api/v1/master-library/documents/import', [
                'files' => [$uploadedZip],
            ], ['Accept' => 'application/json']);

        $response->assertStatus(201);
        $this->assertCount(2, $response->json('data'));
        $this->assertDatabaseHas('master_folders', ['name' => 'Hygiene']);
        $this->assertDatabaseHas('master_documents', ['source_filename' => '01_Sample_SOP.docx', 'source_format' => 'docx']);
        $this->assertDatabaseHas('master_documents', ['source_filename' => '02_Daily_Checklist.xlsx', 'source_format' => 'xlsx', 'doc_type' => 'record']);

        @unlink($docxPath);
        @unlink($xlsxPath);
        @unlink($zipPath);
    }

    public function test_staff_suggests_changes_and_only_owner_can_publish(): void
    {
        $doc = MasterDocument::first();
        $originalHtml = $doc->content_html;

        // Staff edit becomes a suggested version
        Sanctum::actingAs($this->staff);
        $staffEdit = $this->putJson("/api/v1/master-library/documents/{$doc->id}", [
            'content_html' => '<p>Updated wording suggested by Staff</p>',
            'change_note' => 'Clarified cleaning step',
        ]);

        $staffEdit->assertStatus(200)
            ->assertJsonPath('data.status', 'pending_review');

        // Live master HTML stays unchanged until Owner publishes
        $this->assertEquals($originalHtml, $doc->fresh()->content_html);

        // Staff cannot publish
        $this->postJson("/api/v1/master-library/documents/{$doc->id}/publish")
            ->assertStatus(403);

        // Owner publishes the suggested version
        $versionId = $staffEdit->json('suggested_version.id');
        Sanctum::actingAs($this->owner);
        $publish = $this->postJson("/api/v1/master-library/documents/{$doc->id}/publish", [
            'version_id' => $versionId,
        ]);

        $publish->assertStatus(200)
            ->assertJsonPath('data.status', 'issued');
        $this->assertEquals('<p>Updated wording suggested by Staff</p>', $doc->fresh()->content_html);
    }

    public function test_replace_placeholders_and_bulk_actions_and_client_isolation(): void
    {
        $doc = MasterDocument::create([
            'folder_id' => MasterFolder::first()->id,
            'title' => 'Real Client Conversion Test',
            'doc_type' => 'sop',
            'status' => 'draft',
            'content_html' => '<p>Welcome to Snow World Marine. Snow World Marine follows BRCGS.</p>',
            'created_by' => $this->owner->id,
        ]);

        Sanctum::actingAs($this->owner);
        $replace = $this->postJson("/api/v1/master-library/documents/{$doc->id}/replace-placeholders", [
            'find' => 'Snow World Marine',
            'replace_with' => '{{client.name}}',
        ]);

        $replace->assertStatus(200)
            ->assertJsonPath('replacements', 2);
        $this->assertStringContainsString('{{client.name}}', $doc->fresh()->content_html);

        $bulk = $this->postJson('/api/v1/master-library/documents/bulk', [
            'document_ids' => [$doc->id],
            'action' => 'publish',
        ]);
        $bulk->assertStatus(200);
        $this->assertEquals('issued', $doc->fresh()->status);

        // Client cannot access Master Library endpoints
        Sanctum::actingAs($this->clientUser);
        $this->getJson('/api/v1/master-library/documents')
            ->assertStatus(403);
    }
}
