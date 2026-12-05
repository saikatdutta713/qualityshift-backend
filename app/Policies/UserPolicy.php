<?php

namespace App\Policies;

use App\Models\User;

class UserPolicy
{
    /**
     * Determine whether the user can view any users.
     */
    public function viewAny(User $user): bool
    {
        return $user->can('users.view');
    }

    /**
     * Determine whether the user can view the user model.
     */
    public function view(User $user, User $model): bool
    {
        return $user->can('users.view') || $user->id === $model->id;
    }

    /**
     * Determine whether the user can create users.
     */
    public function create(User $user): bool
    {
        return $user->can('users.create');
    }

    /**
     * Determine whether the user can update the user.
     */
    public function update(User $user, User $model): bool
    {
        return $user->can('users.update') || $user->id === $model->id;
    }

    /**
     * Determine whether the user can manage the account status (activate/deactivate).
     */
    public function manageStatus(User $user, User $model): bool
    {
        // Must have permission and cannot deactivate their own account (prevents lockout)
        return $user->can('users.manage-status') && $user->id !== $model->id;
    }

    /**
     * Determine whether the user can assign roles.
     */
    public function assignRoles(User $user, User $model): bool
    {
        return $user->can('users.assign-roles');
    }

    /**
     * Determine whether the user can delete the user.
     */
    public function delete(User $user, User $model): bool
    {
        // Must have permission and cannot delete their own account
        return $user->can('users.delete') && $user->id !== $model->id;
    }
}
