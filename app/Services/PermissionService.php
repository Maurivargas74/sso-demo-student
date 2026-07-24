<?php

namespace App\Services;

use App\Events\RbacUpdated;
use App\Exceptions\PermissionDeniedException;
use App\Models\Team;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Laravel\Passport\Client;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class PermissionService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], string $search = ''): LengthAwarePaginator
    {
        return Permission::query()
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->when(
                $filters['client_id'] ?? null,
                fn ($q, $clientId) => $this->applyClientFilter($q, $clientId)
            )
            ->latest()
            ->paginate(15);
    }

    /**
     * Filter query by OAuth client system_prefix.
     */
    private function applyClientFilter($query, string $clientId): void
    {
        $client = Client::find($clientId);

        if ($client && $client->system_prefix) {
            $query->where('name', 'like', $client->system_prefix.'.%');
        }
    }

    /**
     * Get all OAuth clients that have a system_prefix set.
     *
     * @return Collection<int, Client>
     */
    public function getClientsWithPrefixes(): Collection
    {
        return Client::query()
            ->whereNotNull('system_prefix')
            ->where('system_prefix', '!=', '')
            ->where('revoked', false)
            ->orderBy('name')
            ->get();
    }

    /**
     * Import permissions from a JSON array of names.
     *
     * Creates permissions that don't already exist, skips duplicates.
     * Optionally filters to only permissions matching a client's system_prefix.
     *
     * @param  array<int, string>  $names
     * @return array{created: int, skipped: int, created_names: list<string>}
     */
    public function importFromJson(array $names, ?string $guardName = null, ?string $clientId = null): array
    {
        $guard = $guardName ?? 'web';
        $prefix = null;

        if ($clientId) {
            $client = Client::find($clientId);
            $prefix = $client?->system_prefix;
        }

        $existingNames = Permission::pluck('name')->flip()->all();
        $createdNames = [];
        $created = 0;
        $skipped = 0;

        foreach ($names as $name) {
            $name = trim($name);

            if ($name === '') {
                continue;
            }

            if (isset($existingNames[$name])) {
                $skipped++;

                continue;
            }

            if ($prefix && ! str_starts_with($name, $prefix.'.')) {
                $skipped++;

                continue;
            }

            Permission::create([
                'name' => $name,
                'guard_name' => $guard,
            ]);

            $existingNames[$name] = true;
            $createdNames[] = $name;
            $created++;
        }

        if ($created > 0) {
            $change = RbacChangeTracker::record(
                scope: 'permission',
                operation: 'import',
                entityType: Permission::class,
                entityId: null,
                newValues: ['names' => $createdNames],
                metadata: ['count' => $created, 'guard_name' => $guard, 'client_id' => $clientId],
            );

            RbacUpdated::dispatch($change);
        }

        return [
            'created' => $created,
            'skipped' => $skipped,
            'created_names' => $createdNames,
        ];
    }

    public function findOrFail(int|string $id): Permission
    {
        return Permission::findOrFail($id);
    }

    /** @return array<string, mixed> */
    public function formState(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Permission
    {
        $permission = Permission::create([
            'name' => $data['name'],
            'guard_name' => $data['guard_name'],
        ]);

        $change = RbacChangeTracker::record(
            scope: 'permission',
            operation: 'create',
            entityType: Permission::class,
            entityId: null,
            newValues: ['name' => $permission->name, 'guard_name' => $permission->guard_name],
        );

        RbacUpdated::dispatch($change);

        return $permission;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Permission $permission, array $data): void
    {
        $oldName = $permission->name;

        $permission->update([
            'name' => $data['name'],
            'guard_name' => $data['guard_name'],
        ]);

        $change = RbacChangeTracker::record(
            scope: 'permission',
            operation: 'update',
            entityType: Permission::class,
            entityId: null,
            oldValues: ['name' => $oldName],
            newValues: ['name' => $permission->name, 'guard_name' => $permission->guard_name],
        );

        RbacUpdated::dispatch($change);
    }

    public function delete(Permission $permission): void
    {
        $permissionName = $permission->name;

        $permission->delete();

        $change = RbacChangeTracker::record(
            scope: 'permission',
            operation: 'delete',
            entityType: Permission::class,
            entityId: null,
            oldValues: ['name' => $permissionName],
        );

        RbacUpdated::dispatch($change);
    }

    /**
     * Remove all role assignments for a user across every team context.
     */
    public function clearUserRoles(string $userId): void
    {
        $tableNames = config('permission.table_names');
        $columnNames = config('permission.column_names');

        DB::table($tableNames['model_has_roles'])
            ->where('model_type', User::class)
            ->where($columnNames['model_morph_key'], $userId)
            ->delete();
    }

    /**
     * Assign a role to a user in a specific team context.
     */
    public function assignRoleToUser(string $userId, int $roleId, int $teamId): void
    {
        $user = User::query()->findOrFail($userId);
        $team = Team::query()->findOrFail($teamId);

        $role = Role::query()
            ->where('id', $roleId)
            ->where('team_id', $team->id)
            ->firstOrFail();

        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($team->id);

        try {
            $user->assignRole($role);
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }

    /**
     * Get all permissions for user in specific team context.
     *
     * @return Collection<int, string>
     */
    public function getUserPermissions(User $user, Team $team): Collection
    {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($team->id);

        try {
            return $user->getAllPermissions()
                ->pluck('name')
                ->values();
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }

    /**
     * Check if user has specific permission in team context.
     */
    public function checkPermission(User $user, string $permission, Team $team): bool
    {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($team->id);

        try {
            return $user->checkPermissionTo($permission);
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }

    /**
     * Validate user has permission in team context.
     *
     * @throws PermissionDeniedException
     */
    public function validatePermission(User $user, string $permission, Team $team): void
    {
        if (! $this->checkPermission($user, $permission, $team)) {
            throw new PermissionDeniedException("User does not have permission: {$permission}");
        }
    }

    /**
     * Get all roles for user in specific team context.
     *
     * @return Collection<int, string>
     */
    public function getUserRoles(User $user, Team $team): Collection
    {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($team->id);

        try {
            return $user->roles()
                ->where('roles.team_id', $team->id)
                ->pluck('name')
                ->values();
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }

    /**
     * Get all roles with their permissions for user in specific team context.
     *
     * @return Collection<int, array{name: string, guard_name: string, team: string|null, permissions: list<string>}>
     */
    public function getUserRolesWithPermissions(User $user, Team $team): Collection
    {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($team->id);

        try {
            return $user->roles()
                ->where('roles.team_id', $team->id)
                ->with('permissions:id,name,guard_name')
                ->get()
                ->map(fn ($role) => [
                    'name' => $role->name,
                    'guard_name' => $role->guard_name,
                    'team' => $team->slug,
                    'permissions' => $role->permissions->pluck('name')->toArray(),
                ]);
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }

    /**
     * Check if user has specific role in team context.
     */
    public function hasRole(User $user, string $role, Team $team): bool
    {
        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($team->id);

        try {
            return $user->hasRole($role);
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }

    /**
     * Check if user has any of the specified roles in team context.
     *
     * @param  array<int, string>  $roles
     */
    public function hasAnyRole(User $user, array $roles, Team $team): bool
    {
        foreach ($roles as $role) {
            if ($this->hasRole($user, $role, $team)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Check if user has all specified roles in team context.
     *
     * @param  array<int, string>  $roles
     */
    public function hasAllRoles(User $user, array $roles, Team $team): bool
    {
        foreach ($roles as $role) {
            if (! $this->hasRole($user, $role, $team)) {
                return false;
            }
        }

        return true;
    }
}
