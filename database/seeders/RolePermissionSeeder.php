<?php

namespace Database\Seeders;

use App\Models\Team;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class RolePermissionSeeder extends Seeder
{
    public function run(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();

        $adminTeam = Team::firstOrCreate(
            ['slug' => 'admin-team'],
            ['name' => 'Admin Team', 'is_active' => true]
        );

        $devTeam = Team::firstOrCreate(
            ['slug' => 'dev-team'],
            ['name' => 'Development Team', 'is_active' => true]
        );

        $this->seedPermissions();
        $this->seedAdminTeamRoles($adminTeam);
        $this->seedDevTeamRoles($devTeam);
    }

    private function seedPermissions(): void
    {
        $permissions = [
            'oauth.users.view',
            'oauth.users.create',
            'oauth.users.edit',
            'oauth.users.delete',
            'oauth.teams.view',
            'oauth.teams.create',
            'oauth.teams.edit',
            'oauth.teams.delete',
            'oauth.roles.view',
            'oauth.roles.create',
            'oauth.roles.edit',
            'oauth.roles.delete',
            'oauth.permissions.view',
            'oauth.permissions.create',
            'oauth.permissions.edit',
            'oauth.permissions.delete',
            'oauth.clients.view',
            'oauth.clients.create',
            'oauth.clients.edit',
            'oauth.clients.delete',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }
    }

    private function seedAdminTeamRoles(Team $team): void
    {
        setPermissionsTeamId($team->id);

        $adminRole = Role::firstOrCreate([
            'name' => 'admin',
            'team_id' => $team->id,
            'guard_name' => 'web',
        ]);
        $adminRole->syncPermissions(Permission::query()->pluck('name')->all());

        $userRole = Role::firstOrCreate([
            'name' => 'user',
            'team_id' => $team->id,
            'guard_name' => 'web',
        ]);
        $userRole->syncPermissions(['oauth.users.view', 'oauth.teams.view', 'oauth.roles.view']);
    }

    private function seedDevTeamRoles(Team $team): void
    {
        setPermissionsTeamId($team->id);

        $devRole = Role::firstOrCreate([
            'name' => 'developer',
            'team_id' => $team->id,
            'guard_name' => 'web',
        ]);
        $devRole->syncPermissions(['oauth.users.view', 'oauth.teams.view', 'oauth.roles.view', 'oauth.clients.view']);
    }
}
