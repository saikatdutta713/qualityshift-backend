<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientOrganization extends Model
{
    use HasFactory, SoftDeletes;

    protected $fillable = [
        'name',
        'code',
        'status',
        'contact_email',
        'contact_phone',
        'address',
        'logo',
        'industry',
        'standards',
        'doc_prefix',
        'default_issue_no',
        'default_rev_no',
        'prepared_by_title',
        'incharge_title',
        'approved_by_title',
        'director_title',
        'payment_status',
        'renewal_date',
        'lapse_behavior',
    ];

    protected $casts = [
        'standards' => 'array',
        'renewal_date' => 'date:Y-m-d',
    ];

    /**
     * Relationship: Users belonging to this client organization.
     */
    public function users(): HasMany
    {
        return $this->hasMany(User::class, 'client_organization_id');
    }

    /**
     * Relationship: Staff members assigned to this client organization.
     */
    public function assignedStaff(): BelongsToMany
    {
        return $this->belongsToMany(
            User::class,
            'staff_client_assignments',
            'client_organization_id',
            'user_id'
        )->withTimestamps();
    }

    /**
     * Compute workspace access state based on status, advance payment, and renewal date.
     */
    public function workspaceAccessMode(): string
    {
        if ($this->status !== 'active') {
            return 'locked';
        }

        if ($this->renewal_date && $this->renewal_date->isPast()) {
            return $this->lapse_behavior === 'locked' ? 'locked' : 'read_only';
        }

        if ($this->payment_status !== 'paid') {
            return 'payment_pending';
        }

        return 'full';
    }

    /**
     * Check if client organization is active.
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
