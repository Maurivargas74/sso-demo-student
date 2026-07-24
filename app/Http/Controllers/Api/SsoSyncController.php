<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\RbacChange;
use App\Models\Team;
use App\Models\User;
use App\Services\SsoPermissionFilter;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

class SsoSyncController extends Controller
{
    public function __construct(
        private readonly SsoPermissionFilter $filter
    ) {}

    /**
     * Get RBAC changes within a date range, filtered by client's system_prefix
     * (only permission-related changes; non-permission changes are not filtered).
     *
     * GET /api/sso/sync?from=2026-01-01T00:00:00Z&to=2026-06-30T23:59:59Z
     */
    public function sync(Request $request): JsonResponse
    {
        $request->validate([
            'from' => ['required', 'date'],
            'to' => ['required', 'date', 'after:from'],
        ]);

        $from = $request->input('from');
        $to = $request->input('to');

        $client = $request->attributes->get('oauth_client');
        $prefix = $this->filter->getPrefix($client);

        $rawChanges = RbacChange::query()
            ->where('changed_at', '>=', $from)
            ->where('changed_at', '<=', $to)
            ->orderBy('changed_at')
            ->get();

        $entityNames = $this->resolveEntityNames($rawChanges);

        $changes = $rawChanges
            ->map(fn (RbacChange $change) => $this->formatChange($change, $entityNames))
            ->all();

        $filtered = $this->filter->filterChanges($changes, $prefix);

        return response()->json([
            'from' => $from,
            'to' => $to,
            'changes' => $filtered,
        ]);
    }

    /**
     * Format a single RbacChange as a delta payload. Identifiers use stable
     * strings (permission name, user UUID, role name, team slug) — no internal integer IDs.
     *
     * @param  array<string, string>  $entityNames
     * @return array<string, mixed>
     */
    private function formatChange(RbacChange $change, array $entityNames): array
    {
        $entityKey = $change->entity_type === null || $change->entity_id === null
            ? null
            : $change->entity_type.':'.$change->entity_id;

        $base = [
            'change_scope' => $change->change_scope,
            'operation' => $change->operation,
            'entity_type' => $change->entity_type,
            'entity_name' => $entityKey !== null ? ($entityNames[$entityKey] ?? null) : null,
            'old_values' => $change->old_values,
            'new_values' => $change->new_values,
            'changed_at' => $change->changed_at->toIso8601String(),
        ];

        return match ($change->change_scope) {
            'role' => $this->formatRoleChange($base, $change),
            'role_permission' => $this->formatRolePermissionChange($base, $change),
            'permission' => $this->formatPermissionChange($base, $change),
            'user_role' => $this->formatUserRoleChange($base, $change),
            'user_permission' => $this->formatUserPermissionChange($base, $change),
            'team_user' => $this->formatTeamUserChange($base, $change),
            default => $base,
        };
    }

    /**
     * Role created/deleted: payload is just the role name.
     *
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function formatRoleChange(array $base, RbacChange $change): array
    {
        unset($base['old_values'], $base['new_values']);

        return [
            ...$base,
            'role' => $change->metadata['role_name'] ?? $base['entity_name'],
        ];
    }

    /**
     * Role permission assignment: diff of permission names.
     *
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function formatRolePermissionChange(array $base, RbacChange $change): array
    {
        $old = $change->old_values['permissions'] ?? [];
        $new = $change->new_values['permissions'] ?? [];

        return [
            ...$base,
            'role' => $change->metadata['role_name'] ?? $base['entity_name'],
            'old_permissions' => array_values($old),
            'new_permissions' => array_values($new),
        ];
    }

    /**
     * Permission created/updated/deleted: payload is the permission name.
     *
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function formatPermissionChange(array $base, RbacChange $change): array
    {
        $name = $change->new_values['name']
            ?? $change->old_values['name']
            ?? $base['entity_name'];

        unset($base['old_values'], $base['new_values']);

        return [
            ...$base,
            'name' => $name,
        ];
    }

    /**
     * User role assignment: roles and teams as string arrays.
     *
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function formatUserRoleChange(array $base, RbacChange $change): array
    {
        $new = $change->new_values ?? [];

        return [
            ...$base,
            'user' => $base['entity_name'],
            'is_active' => $new['is_active'] ?? null,
            'roles' => array_values($new['roles'] ?? []),
        ];
    }

    /**
     * User permission assignment: permissions as string array.
     *
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function formatUserPermissionChange(array $base, RbacChange $change): array
    {
        $new = $change->new_values ?? [];

        return [
            ...$base,
            'user' => $base['entity_name'],
            'permissions' => array_values($new['permissions'] ?? []),
        ];
    }

    /**
     * Team membership change: teams as string array of slugs.
     *
     * @param  array<string, mixed>  $base
     * @return array<string, mixed>
     */
    private function formatTeamUserChange(array $base, RbacChange $change): array
    {
        $new = $change->new_values ?? [];

        return [
            ...$base,
            'user' => $base['entity_name'],
            'teams' => array_values($new['teams'] ?? []),
        ];
    }

    /**
     * Resolve entity ids from rbac_changes to stable identifiers
     * keyed by "{entity_type}:{entity_id}".
     *
     * @param  Collection<int, RbacChange>  $changes
     * @return array<string, string>
     */
    private function resolveEntityNames(Collection $changes): array
    {
        $byType = [];
        foreach ($changes as $change) {
            if ($change->entity_type === null || $change->entity_id === null) {
                continue;
            }
            $byType[$change->entity_type][] = $change->entity_id;
        }

        $names = [];
        foreach ($byType as $type => $ids) {
            $ids = array_values(array_unique($ids));
            match ($type) {
                Role::class => $names += Role::query()->whereIn('id', $ids)->get()->mapWithKeys(
                    fn (Role $r) => [$type.':'.$r->id => $r->name]
                )->all(),
                Permission::class => $names += Permission::query()->whereIn('id', $ids)->get()->mapWithKeys(
                    fn (Permission $p) => [$type.':'.$p->id => $p->name]
                )->all(),
                User::class => $names += User::query()->whereIn('id', $ids)->get()->mapWithKeys(
                    fn (User $u) => [$type.':'.$u->id => $u->id]
                )->all(),
                Team::class => $names += Team::query()->whereIn('id', $ids)->get()->mapWithKeys(
                    fn (Team $t) => [$type.':'.$t->id => $t->slug]
                )->all(),
                default => null,
            };
        }

        return $names;
    }

    /**
     * Full RBAC snapshot filtered by client's system_prefix.
     *
     * GET /api/sso/sync/snapshot
     */
    public function snapshot(Request $request): JsonResponse
    {
        $client = $request->attributes->get('oauth_client');
        $prefix = $this->filter->getPrefix($client);

        $allPermissions = Permission::pluck('name')->toArray();
        $filteredPermissions = $this->filter->filterPermissions($allPermissions, $prefix);

        $roles = Role::with('permissions:id,name,guard_name')
            ->get()
            ->map(fn (Role $role) => [
                'name' => $role->name,
                'guard_name' => $role->guard_name,
                'team' => $this->teamSlug($role->team_id),
                'permissions' => $role->permissions->pluck('name')->toArray(),
            ])
            ->all();

        $filteredRoles = $this->filter->filterRoles($roles, $prefix);

        $teams = Team::where('is_active', true)
            ->orderBy('name')
            ->get()
            ->map(fn (Team $team) => [
                'name' => $team->name,
                'slug' => $team->slug,
            ])
            ->values()
            ->all();

        $allowedRoleNames = array_column($filteredRoles, 'name');
        $roleHasPermissions = $this->fetchRoleHasPermissions($allowedRoleNames, $filteredPermissions);

        $modelHasPermissions = $this->fetchModelHasPermissions($filteredPermissions);
        $modelHasRoles = $this->fetchModelHasRoles($allowedRoleNames);

        return response()->json([
            'roles' => $filteredRoles,
            'permissions' => $filteredPermissions,
            'teams' => $teams,
            'role_has_permissions' => $roleHasPermissions,
            'model_has_permissions' => $modelHasPermissions,
            'model_has_roles' => $modelHasRoles,
        ]);
    }

    private function teamSlug(?int $teamId): ?string
    {
        if ($teamId === null) {
            return null;
        }

        return Team::query()->where('id', $teamId)->value('slug');
    }

    /**
     * Build pivot role_has_permissions using stable names.
     *
     * @param  list<string>  $roleNames
     * @param  list<string>  $permissionNames
     * @return list<array{role: string, permission: string}>
     */
    private function fetchRoleHasPermissions(array $roleNames, array $permissionNames): array
    {
        if ($roleNames === [] || $permissionNames === []) {
            return [];
        }

        return DB::table('role_has_permissions')
            ->join('roles', 'roles.id', '=', 'role_has_permissions.role_id')
            ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
            ->whereIn('roles.name', $roleNames)
            ->whereIn('permissions.name', $permissionNames)
            ->get(['roles.name as role_name', 'permissions.name as permission_name'])
            ->map(fn ($row) => [
                'role' => $row->role_name,
                'permission' => $row->permission_name,
            ])
            ->values()
            ->all();
    }

    /**
     * Build pivot model_has_permissions using stable permission + user UUID + team slug.
     *
     * @param  list<string>  $permissionNames
     * @return list<array{permission: string, user: string, team: string|null}>
     */
    private function fetchModelHasPermissions(array $permissionNames): array
    {
        if ($permissionNames === []) {
            return [];
        }

        $rows = DB::table('model_has_permissions')
            ->join('permissions', 'permissions.id', '=', 'model_has_permissions.permission_id')
            ->whereIn('permissions.name', $permissionNames)
            ->where('model_has_permissions.model_type', User::class)
            ->get([
                'permissions.name as permission_name',
                'model_has_permissions.model_uuid as model_id',
                'model_has_permissions.team_id',
            ]);

        $userIds = $this->resolveUserIds($rows->pluck('model_id')->unique()->all());
        $teamSlugs = $this->resolveTeamSlugs($rows->pluck('team_id')->unique()->all());

        return $rows
            ->map(fn ($row) => [
                'permission' => $row->permission_name,
                'user' => $userIds[$row->model_id] ?? null,
                'team' => $row->team_id === null ? null : ($teamSlugs[(int) $row->team_id] ?? null),
            ])
            ->filter(fn (array $r) => $r['user'] !== null)
            ->values()
            ->all();
    }

    /**
     * Build pivot model_has_roles using stable role name + user UUID + team slug.
     *
     * @param  list<string>  $roleNames
     * @return list<array{role: string, user: string, team: string|null}>
     */
    private function fetchModelHasRoles(array $roleNames): array
    {
        if ($roleNames === []) {
            return [];
        }

        $rows = DB::table('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->whereIn('roles.name', $roleNames)
            ->where('model_has_roles.model_type', User::class)
            ->get([
                'roles.name as role_name',
                'model_has_roles.model_uuid as model_id',
                'model_has_roles.team_id',
            ]);

        $userIds = $this->resolveUserIds($rows->pluck('model_id')->unique()->all());
        $teamSlugs = $this->resolveTeamSlugs($rows->pluck('team_id')->unique()->all());

        return $rows
            ->map(fn ($row) => [
                'role' => $row->role_name,
                'user' => $userIds[$row->model_id] ?? null,
                'team' => $row->team_id === null ? null : ($teamSlugs[(int) $row->team_id] ?? null),
            ])
            ->filter(fn (array $r) => $r['user'] !== null)
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $userIds
     * @return array<string, string>
     */
    private function resolveUserIds(array $userIds): array
    {
        if ($userIds === []) {
            return [];
        }

        return User::query()->whereIn('id', $userIds)->pluck('id', 'id')->all();
    }

    /**
     * @param  array<int, int>  $teamIds
     * @return array<int, string>
     */
    private function resolveTeamSlugs(array $teamIds): array
    {
        if ($teamIds === []) {
            return [];
        }

        return Team::query()->whereIn('id', $teamIds)->pluck('slug', 'id')->all();
    }
}
