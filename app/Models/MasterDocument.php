<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MasterDocument extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'folder_id',
        'header_template_id',
        'title',
        'doc_code',
        'doc_type',
        'department',
        'standards',
        'industries',
        'page_orientation',
        'status',
        'current_version',
        'content_html',
        'editable_sections',
        'source_filename',
        'source_format',
        'import_warnings',
        'sort_order',
        'is_archived',
        'created_by',
        'updated_by',
        'published_by',
        'published_at',
    ];

    protected $casts = [
        'standards' => 'array',
        'industries' => 'array',
        'editable_sections' => 'array',
        'import_warnings' => 'array',
        'current_version' => 'integer',
        'sort_order' => 'integer',
        'is_archived' => 'boolean',
        'published_at' => 'datetime',
    ];

    public function folder(): BelongsTo
    {
        return $this->belongsTo(MasterFolder::class, 'folder_id');
    }

    public function headerTemplate(): BelongsTo
    {
        return $this->belongsTo(DocumentHeaderTemplate::class, 'header_template_id');
    }

    public function versions(): HasMany
    {
        return $this->hasMany(MasterDocumentVersion::class, 'master_document_id')->orderByDesc('version_number');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
