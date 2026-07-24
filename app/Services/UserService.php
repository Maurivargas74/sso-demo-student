<?php

namespace App\Services;

use App\Events\RbacUpdated;
use App\Models\Team;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class UserService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], string $search = ''): LengthAwarePaginator
    {
        return User::query()
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%")->orWhere('email', 'like', "%{$search}%"))
            ->when(isset($filters['is_active']), fn ($q) => $q->where('is_active', $filters['is_active']))
            ->latest()
            ->paginate(15);
    }

    public function findOrFail(int|string $id): User
    {
        return User::findOrFail($id);
    }

    /**
     * @return array<string, mixed>
     */
    public function formState(): array
    {
        return [
            'teams' => Team::query()->where('is_active', true)->get(['id', 'name', 'slug']),
            'roles' => Role::all(['id', 'name', 'team_id']),
            'permissions' => Permission::all(['id', 'name']),
        ];
    }

    /**
     * Get the user's direct permission IDs grouped by team.
     *
     * @return Collection<int, Collection<int, int>>
     */
    public function permissionsByTeam(User $user): Collection
    {
        $columnNames = config('permission.column_names');

        return DB::table(config('permission.table_names.model_has_permissions'))
            ->where('model_type', User::class)
            ->where($columnNames['model_morph_key'], $user->getKey())
            ->get(['team_id', 'permission_id'])
            ->groupBy('team_id')
            ->map(fn ($rows) => $rows->pluck('permission_id'));
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): User
    {
        $user = User::create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => Hash::make($data['password'] ?? str()->random(16)),
            'is_active' => $data['is_active'] ?? true,
        ]);

        if (! empty($data['team_ids'])) {
            $user->teams()->sync(array_map('intval', $data['team_ids']));
        }

        if (! empty($data['role_ids'])) {
            $user->syncRoles(array_map('intval', $data['role_ids']));
        }

        $permissionTeamId = isset($data['permission_team_id']) ? (int) $data['permission_team_id'] : null;

        if (array_key_exists('permission_ids', $data)) {
            $this->syncPermissionsForTeam($user, $data['permission_ids'] ?? [], $permissionTeamId);
        }

        $this->recordUserChanges(
            $user,
            oldTeams: [],
            newTeams: $user->teams()->pluck('slug')->all(),
            oldRoles: [],
            newRoles: $user->roles()->pluck('name')->all(),
            oldPermissions: [],
            newPermissions: $user->permissions()->pluck('name')->all(),
            permissionTeamId: $permissionTeamId,
        );

        return $user;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(User $user, array $data): void
    {
        $attributes = array_filter([
            'name' => $data['name'] ?? null,
            'email' => $data['email'] ?? null,
            'is_active' => $data['is_active'] ?? null,
        ], fn ($v) => $v !== null);

        if (! empty($data['password'])) {
            $attributes['password'] = Hash::make($data['password']);
        }

        $oldTeams = $user->teams()->pluck('slug')->all();
        $oldRoles = $user->roles()->pluck('name')->all();
        $oldPermissions = $user->permissions()->pluck('name')->all();

        $user->update($attributes);

        if (array_key_exists('team_ids', $data)) {
            $user->teams()->sync(array_map('intval', $data['team_ids'] ?? []));
        }

        if (array_key_exists('role_ids', $data)) {
            $user->syncRoles(array_map('intval', $data['role_ids'] ?? []));
        }

        $permissionTeamId = array_key_exists('permission_ids', $data)
            ? (isset($data['permission_team_id']) ? (int) $data['permission_team_id'] : null)
            : null;

        if (array_key_exists('permission_ids', $data)) {
            $this->syncPermissionsForTeam($user, $data['permission_ids'] ?? [], $permissionTeamId);
        }

        $user = $user->fresh();

        $newTeams = $user->teams()->pluck('slug')->all();
        $newRoles = $user->roles()->pluck('name')->all();
        $newPermissions = $user->permissions()->pluck('name')->all();

        $this->recordUserChanges(
            $user,
            oldTeams: $oldTeams,
            newTeams: $newTeams,
            oldRoles: $oldRoles,
            newRoles: $newRoles,
            oldPermissions: $oldPermissions,
            newPermissions: $newPermissions,
            permissionTeamId: $permissionTeamId,
        );
    }

    public function delete(User $user): void
    {
        $userId = $user->id;
        $user->delete();

        $change = RbacChangeTracker::record(
            scope: 'user_role',
            operation: 'delete',
            entityType: User::class,
            entityId: null,
            oldValues: ['user_id' => $userId],
            metadata: ['user_id' => $userId],
        );

        RbacUpdated::dispatch($change);
    }

    /**
     * Sync direct permissions for a user within a specific team context.
     *
     * @param  array<int, string|int>  $permissionIds
     */
    private function syncPermissionsForTeam(User $user, array $permissionIds, ?int $teamId): void
    {
        if ($teamId === null) {
            return;
        }

        $permissionIds = array_map('intval', $permissionIds);

        $previousTeamId = getPermissionsTeamId();
        setPermissionsTeamId($teamId);

        try {
            $user->syncPermissions($permissionIds);
        } finally {
            setPermissionsTeamId($previousTeamId);
        }
    }

    /**
     * @param  list<string>  $oldTeams
     * @param  list<string>  $newTeams
     * @param  list<string>  $oldRoles
     * @param  list<string>  $newRoles
     * @param  list<string>  $oldPermissions
     * @param  list<string>  $newPermissions
     */
    private function recordUserChanges(
        User $user,
        array $oldTeams,
        array $newTeams,
        array $oldRoles,
        array $newRoles,
        array $oldPermissions,
        array $newPermissions,
        ?int $permissionTeamId = null,
    ): void {
        $userId = $user->id;

        if ($oldTeams !== $newTeams) {
            $change = RbacChangeTracker::record(
                scope: 'team_user',
                operation: 'sync',
                entityType: User::class,
                entityId: null,
                oldValues: ['teams' => $oldTeams],
                newValues: ['teams' => $newTeams],
                metadata: ['user_id' => $userId],
            );

            RbacUpdated::dispatch($change);
        }

        if ($oldRoles !== $newRoles) {
            $change = RbacChangeTracker::record(
                scope: 'user_role',
                operation: 'sync',
                entityType: User::class,
                entityId: null,
                oldValues: ['roles' => $oldRoles, 'is_active' => (bool) $user->is_active],
                newValues: ['roles' => $newRoles, 'is_active' => (bool) $user->is_active],
                metadata: ['user_id' => $userId],
            );

            RbacUpdated::dispatch($change);
        }

        if ($oldPermissions !== $newPermissions) {
            $change = RbacChangeTracker::record(
                scope: 'user_permission',
                operation: 'sync',
                entityType: User::class,
                entityId: null,
                oldValues: ['permissions' => $oldPermissions, 'team_id' => $permissionTeamId],
                newValues: ['permissions' => $newPermissions, 'team_id' => $permissionTeamId],
                metadata: ['user_id' => $userId, 'team_id' => $permissionTeamId],
            );

            RbacUpdated::dispatch($change);
        }
    }
}
