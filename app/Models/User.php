<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, HasRoles, Notifiable, SoftDeletes;

    /**
     * Guard name for Spatie permissions.
     */
    protected string $guard_name = 'web';

    /**
     * The attributes that are mass assignable.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'status',
        'client_organization_id',
        'access_expires_at',
        'allow_pdf_download',
        'notification_preferences',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var array<int, string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'access_expires_at' => 'datetime',
            'allow_pdf_download' => 'boolean',
            'notification_preferences' => 'array',
        ];
    }

    /**
     * Relationship: The client organization this user belongs to (if any).
     */
    public function clientOrganization(): BelongsTo
    {
        return $this->belongsTo(ClientOrganization::class, 'client_organization_id');
    }

    /**
     * Relationship: Client organizations assigned to a Staff member.
     */
    public function assignedClients(): BelongsToMany
    {
        return $this->belongsToMany(
            ClientOrganization::class,
            'staff_client_assignments',
            'user_id',
            'client_organization_id'
        )->withTimestamps();
    }

    /**
     * Check if temporary access (e.g. Auditor invite) has expired.
     */
    public function isAccessExpired(): bool
    {
        return $this->access_expires_at !== null && $this->access_expires_at->isPast();
    }

    /**
     * Check if user account is currently active.
     */
    public function isActive(): bool
    {
        return $this->status === 'active';
    }
}
