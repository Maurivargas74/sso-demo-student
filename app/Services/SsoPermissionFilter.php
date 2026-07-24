<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Passport\Client;
use Laravel\Passport\Token;

class SsoPermissionFilter
{
    /**
     * Resolve the OAuth client from the current access token.
     */
    public function resolveClientFromToken(?Token $token): ?Client
    {
        if (! $token || ! $token->client) {
            return null;
        }

        return $token->client;
    }

    /**
     * Resolve the OAuth client from the request, supporting both
     * user tokens (auth:api) and client credentials tokens.
     */
    public function resolveClientFromRequest(Request $request): ?Client
    {
        if ($request->user() && $request->user()->token()) {
            return $this->resolveClientFromToken($request->user()->token());
        }

        $guard = Auth::guard('api');

        if (method_exists($guard, 'client')) {
            return $guard->client();
        }

        return null;
    }

    /**
     * Get the system_prefix for a client.
     */
    public function getPrefix(?Client $client): ?string
    {
        return $client?->system_prefix;
    }

    /**
     * Filter a list of permission names by the system prefix.
     *
     * Permissions follow the format: {prefix}.{module}.{action} or {prefix}.{action}
     *
     * @param  iterable<string>  $permissions
     * @return array<int, string>
     */
    public function filterPermissions(iterable $permissions, ?string $prefix): array
    {
        if ($prefix === null || $prefix === '') {
            return [...$permissions];
        }

        $filtered = [];
        $dotPrefix = $prefix.'.';

        foreach ($permissions as $permission) {
            if (str_starts_with($permission, $dotPrefix)) {
                $filtered[] = $permission;
            }
        }

        return $filtered;
    }

    /**
     * Filter role permissions by prefix, returning roles with only their matching permissions.
     *
     * @param  array<int, array{name: string, guard_name: string, team: string|null, permissions: list<string>}>  $roles
     * @return array<int, array{name: string, guard_name: string, team: string|null, permissions: list<string>}>
     */
    public function filterRoles(array $roles, ?string $prefix): array
    {
        if ($prefix === null || $prefix === '') {
            return $roles;
        }

        $filtered = [];
        $dotPrefix = $prefix.'.';

        foreach ($roles as $role) {
            $matchingPermissions = array_values(array_filter(
                $role['permissions'],
                fn (string $p) => str_starts_with($p, $dotPrefix)
            ));

            if ($matchingPermissions !== []) {
                $filtered[] = [
                    'name' => $role['name'],
                    'guard_name' => $role['guard_name'],
                    'team' => $role['team'] ?? null,
                    'permissions' => $matchingPermissions,
                ];
            }
        }

        return $filtered;
    }

    /**
     * Filter RBAC change deltas by prefix. Only changes that affect permissions
     * are filtered; non-permission changes (roles without permission data,
     * teams, user assignments without permission data) pass through unchanged.
     *
     * @param  array<int, array<string, mixed>>  $changes
     * @return array<int, array<string, mixed>>
     */
    public function filterChanges(array $changes, ?string $prefix): array
    {
        if ($prefix === null || $prefix === '') {
            return $changes;
        }

        return array_values(array_filter(
            $changes,
            fn (array $change) => $this->changeMatchesPrefix($change, $prefix)
        ));
    }

    /**
     * Check if a single change matches the prefix. Handles both sync scope names
     * (from the database) and webhook scope names (after formatting for dispatch).
     */
    public function changeMatchesPrefix(array $change, string $prefix): bool
    {
        $scope = $change['change_scope'] ?? null;

        if ($scope === 'role') {
            return true;
        }

        if ($scope === 'team_user' || $scope === 'user_role' || $scope === 'user_assignments') {
            return true;
        }

        if ($scope === 'permission') {
            $name = $change['name'] ?? null;

            if ($name !== null && $name !== '') {
                return str_starts_with($name, $prefix.'.');
            }

            $names = $change['names'] ?? [];
            foreach ($names as $n) {
                if (str_starts_with((string) $n, $prefix.'.')) {
                    return true;
                }
            }

            return false;
        }

        if ($scope === 'role_permission' || $scope === 'role_permissions') {
            $permissions = [];

            if ($scope === 'role_permissions') {
                $permissions = $change['data']['permissions'] ?? [];
            } else {
                $permissions = array_merge(
                    $change['new_permissions'] ?? $change['new_values']['permissions'] ?? [],
                    $change['old_permissions'] ?? $change['old_values']['permissions'] ?? []
                );
            }

            foreach ($permissions as $perm) {
                if (str_starts_with((string) $perm, $prefix.'.')) {
                    return true;
                }
            }

            return false;
        }

        if ($scope === 'user_permission' || $scope === 'user_permissions') {
            $permissions = [];

            if ($scope === 'user_permissions') {
                $permissions = $change['data']['permissions'] ?? [];
            } else {
                $permissions = $change['permissions'] ?? $change['new_values']['permissions'] ?? [];
            }

            foreach ($permissions as $perm) {
                if (str_starts_with((string) $perm, $prefix.'.')) {
                    return true;
                }
            }

            return false;
        }

        return true;
    }

    /**
     * Filter permissions inside a formatted webhook change by prefix.
     *
     * @param  array<string, mixed>  $change
     * @return array<string, mixed>
     */
    public function filterWebhookChangePermissions(array $change, ?string $prefix): array
    {
        if ($prefix === null || $prefix === '') {
            return $change;
        }

        $dotPrefix = $prefix.'.';

        if (isset($change['data']['permissions']) && is_array($change['data']['permissions'])) {
            $change['data']['permissions'] = array_values(array_filter(
                $change['data']['permissions'],
                fn (string $p) => str_starts_with($p, $dotPrefix)
            ));
        }

        if (isset($change['data']['roles']) && is_array($change['data']['roles'])) {
            $change['data']['roles'] = array_values(array_filter(
                $change['data']['roles'],
                fn (string $r) => str_starts_with($r, $dotPrefix)
            ));
        }

        return $change;
    }
}
