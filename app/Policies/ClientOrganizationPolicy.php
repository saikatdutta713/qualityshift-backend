<?php

namespace App\Policies;

use App\Models\ClientOrganization;
use App\Models\User;

class ClientOrganizationPolicy
{
    /**
     * Determine whether the user can view any client organizations.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('clients.view');
    }

    /**
     * Determine whether the user can view the client organization.
     * Enforces tenant isolation for Client role users.
     */
    public function view(User $user, ClientOrganization $client): bool
    {
        if ($user->hasRole('Owner')) {
            return true;
        }

        // Staff may view only their explicitly assigned clients
        if ($user->hasRole('Staff') && $user->can('clients.view')) {
            return $user->assignedClients()->where('client_organizations.id', $client->id)->exists();
        }

        // Client and Auditor users may only view their single assigned client
        if (($user->hasRole('Client') || $user->hasRole('Auditor')) && $user->client_organization_id === $client->id) {
            return true;
        }

        return false;
    }

    /**
     * Determine whether the user can create client organizations.
     */
    public function create(User $user): bool
    {
        return $user->can('clients.create');
    }

    /**
     * Determine whether the user can update the client organization.
     */
    public function update(User $user, ClientOrganization $client): bool
    {
        return $user->can('clients.update');
    }

    /**
     * Determine whether the user can change status of the client organization.
     */
    public function manageStatus(User $user, ClientOrganization $client): bool
    {
        return $user->can('clients.manage-status');
    }
}
