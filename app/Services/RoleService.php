<?php

namespace App\Services;

use App\Events\RbacUpdated;
use App\Models\Team;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class RoleService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], string $search = ''): LengthAwarePaginator
    {
        return Role::query()
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->latest()
            ->paginate(15);
    }

    public function findOrFail(int|string $id): Role
    {
        return Role::findOrFail($id);
    }

    /** @return array<string, mixed> */
    public function formState(): array
    {
        return [
            'teams' => Team::query()->where('is_active', true)->get(['id', 'name', 'slug']),
            'permissions' => Permission::all(['id', 'name']),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Role
    {
        $role = Role::create([
            'name' => $data['name'],
            'guard_name' => $data['guard_name'],
            'team_id' => $data['team_id'] ?? null,
        ]);

        if (! empty($data['permission_ids'])) {
            $role->syncPermissions($this->resolvePermissionNames($data['permission_ids']));
        }

        $permissionNames = $role->permissions->pluck('name')->toArray();

        $change = RbacChangeTracker::record(
            scope: 'role_permission',
            operation: 'create',
            entityType: Role::class,
            entityId: null,
            newValues: ['permissions' => $permissionNames],
            metadata: ['role_name' => $role->name, 'guard_name' => $role->guard_name, 'team_id' => $role->team_id],
        );

        RbacUpdated::dispatch($change);

        $this->recordRoleLifecycle($role, 'create');

        return $role;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Role $role, array $data): void
    {
        $oldPermissions = $role->permissions->pluck('name')->toArray();

        $role->update([
            'name' => $data['name'],
            'guard_name' => $data['guard_name'],
        ]);

        if (array_key_exists('permission_ids', $data)) {
            $role->syncPermissions($this->resolvePermissionNames($data['permission_ids'] ?? []));
        }

        $newPermissions = $role->fresh()->permissions->pluck('name')->toArray();

        $change = RbacChangeTracker::record(
            scope: 'role_permission',
            operation: 'replace',
            entityType: Role::class,
            entityId: null,
            oldValues: ['permissions' => $oldPermissions],
            newValues: ['permissions' => $newPermissions],
            metadata: ['role_name' => $role->name],
        );

        RbacUpdated::dispatch($change);
    }

    /**
     * @param  array<int, int|string>  $ids
     * @return array<int, string>
     */
    private function resolvePermissionNames(array $ids): array
    {
        return Permission::whereIn('id', $ids)->pluck('name', 'id')->all();
    }

    public function delete(Role $role): void
    {
        $roleName = $role->name;

        $role->delete();

        $change = RbacChangeTracker::record(
            scope: 'role',
            operation: 'delete',
            entityType: Role::class,
            entityId: null,
            metadata: ['role_name' => $roleName],
        );

        RbacUpdated::dispatch($change);
    }

    private function recordRoleLifecycle(Role $role, string $operation): void
    {
        $change = RbacChangeTracker::record(
            scope: 'role',
            operation: $operation,
            entityType: Role::class,
            entityId: null,
            metadata: ['role_name' => $role->name, 'guard_name' => $role->guard_name, 'team_id' => $role->team_id],
        );

        RbacUpdated::dispatch($change);
    }
}
