<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class MasterFolder extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'parent_id',
        'name',
        'folder_type',
        'sort_order',
        'is_archived',
        'created_by',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_archived' => 'boolean',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(MasterFolder::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(MasterFolder::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function documents(): HasMany
    {
        return $this->hasMany(MasterDocument::class, 'folder_id')->orderBy('sort_order')->orderBy('title');
    }
}
