<?php

namespace App\Listeners;

use App\Events\RbacUpdated;
use App\Jobs\DispatchWebhook;
use App\Models\RbacChange;
use App\Services\SsoPermissionFilter;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Queue\InteractsWithQueue;
use Laravel\Passport\Client;

class DispatchWebhooks implements ShouldQueue
{
    use InteractsWithQueue;

    public function __construct(
        private readonly SsoPermissionFilter $filter
    ) {}

    public function handle(RbacUpdated $event): void
    {
        $change = $event->change;

        $formatted = $this->formatChangeForWebhook($change);

        if ($formatted === null) {
            return;
        }

        $clients = Client::query()
            ->where('revoked', false)
            ->whereNotNull('webhook_url')
            ->where('webhook_url', '!=', '')
            ->get();

        foreach ($clients as $client) {
            $prefix = $this->filter->getPrefix($client);

            if ($prefix !== null && $prefix !== '' && ! $this->filter->changeMatchesPrefix($formatted, $prefix)) {
                continue;
            }

            $payload = $prefix !== null && $prefix !== ''
                ? $this->filter->filterWebhookChangePermissions($formatted, $prefix)
                : $formatted;

            DispatchWebhook::dispatch(
                $client->webhook_url,
                $client->webhook_secret,
                [$payload]
            );
        }
    }

    /**
     * Format a single change for the webhook payload.
     *
     * @return array<string, mixed>|null
     */
    private function formatChangeForWebhook(RbacChange $change): ?array
    {
        return match ($change->change_scope) {
            'role' => $this->formatRoleChange($change),
            'permission' => $this->formatPermissionChange($change),
            'role_permission' => $this->formatRolePermissionChange($change),
            'user_role' => $this->formatUserRoleChange($change),
            'user_permission' => $this->formatUserPermissionChange($change),
            'team_user' => $this->formatTeamUserChange($change),
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private function formatRoleChange(RbacChange $change): array
    {
        $roleName = $change->metadata['role_name'] ?? null;

        $payload = [
            'change_scope' => 'role',
            'operation' => $change->operation,
        ];

        if ($roleName !== null) {
            $payload['role'] = $roleName;
        }

        if ($change->operation === 'delete' && isset($change->old_values['name'])) {
            $payload['role'] = $change->old_values['name'];
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    private function formatPermissionChange(RbacChange $change): array
    {
        $name = $change->new_values['name']
            ?? ($change->metadata['names'] ?? null)
            ?? $change->old_values['name']
            ?? null;

        $payload = [
            'change_scope' => 'permission',
            'operation' => $change->operation,
        ];

        if ($name !== null) {
            $payload['name'] = $name;
        }

        if (isset($change->new_values['names']) || isset($change->old_values['names'])) {
            $payload['names'] = $change->new_values['names'] ?? $change->old_values['names'] ?? [];
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    private function formatRolePermissionChange(RbacChange $change): array
    {
        return [
            'change_scope' => 'role_permissions',
            'operation' => $change->operation,
            'role' => $change->metadata['role_name'] ?? null,
            'data' => [
                'permissions' => $change->new_values['permissions'] ?? [],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function formatUserRoleChange(RbacChange $change): array
    {
        $new = $change->new_values ?? [];
        $old = $change->old_values ?? [];

        $payload = [
            'change_scope' => 'user_assignments',
            'operation' => $change->operation,
            'user' => $change->metadata['user_id'] ?? null,
            'data' => [
                'is_active' => $new['is_active'] ?? null,
                'roles' => $new['roles'] ?? [],
            ],
        ];

        if ($change->operation === 'delete') {
            $payload['user'] = $change->old_values['user_id'] ?? $payload['user'];
            $payload['data'] = [];
        }

        if (isset($old['user_id']) && $change->operation === 'delete') {
            $payload['user'] = $old['user_id'];
        }

        return $payload;
    }

    /** @return array<string, mixed> */
    private function formatUserPermissionChange(RbacChange $change): array
    {
        return [
            'change_scope' => 'user_permissions',
            'operation' => $change->operation,
            'user' => $change->metadata['user_id'] ?? null,
            'data' => [
                'permissions' => $change->new_values['permissions'] ?? [],
            ],
        ];
    }

    /** @return array<string, mixed> */
    private function formatTeamUserChange(RbacChange $change): array
    {
        $teams = $change->new_values['teams'] ?? [];

        $formattedTeams = array_map(
            fn (string $slug): array => ['slug' => $slug],
            $teams,
        );

        return [
            'change_scope' => 'user_assignments',
            'operation' => $change->operation,
            'user' => $change->metadata['user_id'] ?? null,
            'data' => [
                'teams' => $formattedTeams,
            ],
        ];
    }
}
