<?php

namespace Database\Seeders;

use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RoleAndPermissionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        // Reset cached roles and permissions
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        // 1. Define all permissions grouped by domain
        $permissions = [
            // Dashboard
            'dashboard.view',

            // User management
            'users.view',
            'users.create',
            'users.update',
            'users.delete',
            'users.manage-status',
            'users.assign-roles',

            // Role management
            'roles.view',
            'roles.create',
            'roles.update',
            'roles.delete',
            'roles.assign',
            'roles.manage',

            // Permission management
            'permissions.view',
            'permissions.manage',

            // Client organizations
            'clients.view',
            'clients.create',
            'clients.update',
            'clients.manage-status',

            // Documents (defined now, workflows deferred)
            'documents.view',
            'documents.create',
            'documents.upload',
            'documents.update',
            'documents.archive',
            'documents.restore',
            'documents.publish',
            'documents.submit-for-approval',
            'documents.approve',
            'documents.reject',

            // Audit logs
            'audit-logs.view',
            'audit-logs.export',

            // System settings
            'settings.view',
            'settings.update',
        ];

        foreach ($permissions as $permissionName) {
            Permission::firstOrCreate([
                'name' => $permissionName,
                'guard_name' => 'web',
            ]);
        }

        // 2. Define Roles
        $ownerRole = Role::firstOrCreate(['name' => 'Owner', 'guard_name' => 'web']);
        $staffRole = Role::firstOrCreate(['name' => 'Staff', 'guard_name' => 'web']);
        $clientRole = Role::firstOrCreate(['name' => 'Client', 'guard_name' => 'web']);
        $auditorRole = Role::firstOrCreate(['name' => 'Auditor', 'guard_name' => 'web']);

        // 3. Assign Permissions to Owner
        // Owner has comprehensive administration privileges
        $ownerPermissions = [
            'dashboard.view',
            'users.view',
            'users.create',
            'users.update',
            'users.delete',
            'users.manage-status',
            'users.assign-roles',
            'roles.view',
            'roles.create',
            'roles.update',
            'roles.delete',
            'roles.assign',
            'roles.manage',
            'permissions.view',
            'permissions.manage',
            'clients.view',
            'clients.create',
            'clients.update',
            'clients.manage-status',
            'documents.view',
            'documents.create',
            'documents.upload',
            'documents.update',
            'documents.archive',
            'documents.restore',
            'documents.publish',
            'documents.submit-for-approval',
            'documents.approve',
            'documents.reject',
            'audit-logs.view',
            'audit-logs.export',
            'settings.view',
            'settings.update',
        ];
        $ownerRole->syncPermissions($ownerPermissions);

        // 4. Assign Permissions to Staff
        // Staff has operational capabilities without user/role/permission administration
        $staffPermissions = [
            'dashboard.view',
            'users.view',
            'clients.view',
            'documents.view',
            'documents.create',
            'documents.upload',
            'documents.update',
            'documents.submit-for-approval',
        ];
        $staffRole->syncPermissions($staffPermissions);

        // 5. Assign Permissions to Client
        // Client has access strictly to client-facing dashboard and their document submissions
        $clientPermissions = [
            'dashboard.view',
            'documents.view',
            'documents.upload',
        ];
        $clientRole->syncPermissions($clientPermissions);

        // 6. Assign Permissions to Auditor
        // Auditor has strictly read-only compliance document access scoped to one assigned client
        $auditorPermissions = [
            'dashboard.view',
            'documents.view',
        ];
        $auditorRole->syncPermissions($auditorPermissions);

        // 7. Seed Default Super Administrator (Owner) if not exists
        $defaultOwner = User::firstOrCreate(
            ['email' => 'owner@qualityshift.test'],
            [
                'name' => 'QualityShift Owner',
                'password' => Hash::make('Password123!'),
                'status' => 'active',
                'email_verified_at' => now(),
            ]
        );

        if (! $defaultOwner->hasRole('Owner')) {
            $defaultOwner->assignRole('Owner');
        }
    }
}
