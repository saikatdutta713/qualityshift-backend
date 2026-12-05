<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_header_templates', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('standard_name')->nullable()->index();
            $table->longText('header_html');
            $table->longText('footer_html');
            $table->boolean('is_default')->default(false)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('master_folders', function (Blueprint $table) {
            $table->id();
            $table->foreignId('parent_id')->nullable()->constrained('master_folders')->cascadeOnDelete();
            $table->string('name');
            $table->string('folder_type', 30)->default('custom')->index(); // standard, industry, department, custom
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_archived')->default(false)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('master_documents', function (Blueprint $table) {
            $table->id();
            $table->foreignId('folder_id')->nullable()->constrained('master_folders')->nullOnDelete();
            $table->foreignId('header_template_id')->nullable()->constrained('document_header_templates')->nullOnDelete();
            $table->string('title');
            $table->string('doc_code', 80)->nullable()->index();
            $table->string('doc_type', 20)->default('sop')->index(); // sop, record
            $table->string('department', 120)->nullable()->index();
            $table->json('standards')->nullable();
            $table->json('industries')->nullable();
            $table->string('page_orientation', 20)->default('portrait'); // portrait, landscape
            $table->string('status', 30)->default('draft')->index(); // draft, pending_review, issued, under_revision, obsolete
            $table->unsignedInteger('current_version')->default(1);
            $table->longText('content_html')->nullable();
            $table->json('editable_sections')->nullable();
            $table->string('source_filename')->nullable();
            $table->string('source_format', 20)->nullable(); // docx, xlsx, html, manual
            $table->json('import_warnings')->nullable();
            $table->unsignedInteger('sort_order')->default(0);
            $table->boolean('is_archived')->default(false)->index();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('published_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('published_at')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('master_document_versions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('master_document_id')->constrained('master_documents')->cascadeOnDelete();
            $table->unsignedInteger('version_number');
            $table->longText('content_html')->nullable();
            $table->string('change_note', 500)->nullable();
            $table->string('status', 30)->default('draft')->index(); // draft, suggested, published, rejected
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('master_document_versions');
        Schema::dropIfExists('master_documents');
        Schema::dropIfExists('master_folders');
        Schema::dropIfExists('document_header_templates');
    }
};
