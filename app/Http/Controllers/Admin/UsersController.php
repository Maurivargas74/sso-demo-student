<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\Users\StoreUserRequest;
use App\Http\Requests\Admin\Users\UpdateUserRequest;
use App\Models\User;
use App\Services\UserService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class UsersController
{
    public function __construct(
        private readonly UserService $service
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('oauth.users.view'), 403);

        $search = $request->string('search')->toString();
        $filters = $request->only(['is_active']);

        return view('admin.modules.index', [
            'module' => [
                'key' => 'users',
                'permissionPrefix' => 'oauth.users',
                'title' => 'Users',
                'description' => 'Manage system users',
                'columns' => [
                    ['label' => 'Name', 'value' => 'name'],
                    ['label' => 'Email', 'value' => 'email'],
                    ['label' => 'Active', 'value' => 'is_active'],
                ],
                'filters' => [
                    ['name' => 'is_active', 'label' => 'Status', 'options' => [1 => 'Active', 0 => 'Inactive']],
                ],
            ],
            'records' => $this->service->paginate($filters, $search),
            'search' => $search,
            'filterValues' => $filters,
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('oauth.users.create'), 403);

        $options = $this->service->formState();

        return view('admin.modules.form', [
            'module' => ['key' => 'users', 'permissionPrefix' => 'oauth.users', 'title' => 'Users', 'description' => 'Manage system users'],
            'record' => null,
            'formState' => $this->buildFormState(null, $options),
        ]);
    }

    public function store(StoreUserRequest $request): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.users.create'), 403);

        $this->service->store($request->validated());

        return redirect()
            ->route('admin.users.index')
            ->with('status', 'Record created successfully.');
    }

    public function edit(Request $request, string $record): View
    {
        abort_unless($request->user()->can('oauth.users.edit'), 403);

        $found = $this->service->findOrFail($record);
        $options = $this->service->formState();

        return view('admin.modules.form', [
            'module' => ['key' => 'users', 'permissionPrefix' => 'oauth.users', 'title' => 'Users', 'description' => 'Manage system users'],
            'record' => $found,
            'formState' => $this->buildFormState($found, $options),
        ]);
    }

    public function update(UpdateUserRequest $request, string $record): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.users.edit'), 403);

        $this->service->update($this->service->findOrFail($record), $request->validated());

        return redirect()
            ->route('admin.users.index')
            ->with('status', 'Record updated successfully.');
    }

    public function destroy(Request $request, string $record): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.users.delete'), 403);

        $this->service->delete($this->service->findOrFail($record));

        return redirect()
            ->route('admin.users.index')
            ->with('status', 'Record deleted successfully.');
    }

    /** @param array<string, mixed> $options */
    private function buildFormState(?User $record, array $options): array
    {
        $teamOptions = $options['teams']->pluck('name', 'id')->all();
        $roleOptions = $options['roles']->pluck('name', 'id')->all();
        $permissionOptions = $options['permissions']->pluck('name', 'id')->all();

        $permissionsByTeam = $record ? $this->service->permissionsByTeam($record) : collect();
        $permissionTeamId = old('permission_team_id', $permissionsByTeam->keys()->first());
        $permissionIds = old('permission_ids', $permissionTeamId ? $permissionsByTeam->get($permissionTeamId)?->all() : []);
        $permissionTeamOptions = $record
            ? $record->teams->pluck('name', 'id')->all()
            : $teamOptions;

        return [
            'action' => $record
                ? route('admin.users.update', $record)
                : route('admin.users.store'),
            'method' => $record ? 'PUT' : 'POST',
            'permissionsByTeam' => $permissionsByTeam->map(fn ($ids) => $ids->values()->all())->all(),
            'fields' => [
                ['name' => 'name',               'label' => 'Name',            'type' => 'text',        'value' => $record?->name ?? '',                    'help' => ''],
                ['name' => 'email',              'label' => 'Email',           'type' => 'email',       'value' => $record?->email ?? '',                   'help' => ''],
                ['name' => 'password',           'label' => 'Password',        'type' => 'password',    'value' => '',                                      'help' => 'Leave blank to keep current password.'],
                ['name' => 'is_active',          'label' => 'Active',          'type' => 'checkbox',    'value' => $record?->is_active ?? true,             'help' => ''],
                ['name' => 'team_ids',           'label' => 'Teams',           'type' => 'multiselect', 'value' => $record?->teams->pluck('id')->all() ?? [],  'options' => $teamOptions,       'help' => ''],
                ['name' => 'role_ids',           'label' => 'Roles',           'type' => 'multiselect', 'value' => $record?->roles->pluck('id')->all() ?? [],  'options' => $roleOptions,       'help' => ''],
                ['name' => 'permission_team_id', 'label' => 'Permission team', 'type' => 'select',      'value' => $permissionTeamId,                       'options' => $permissionTeamOptions, 'help' => 'Team context used when assigning direct permissions. Only teams assigned to the user are available.'],
                ['name' => 'permission_ids',     'label' => 'Permissions',     'type' => 'multiselect', 'value' => $permissionIds ?? [],                      'options' => $permissionOptions, 'help' => 'Direct permissions assigned within the selected team.'],
            ],
        ];
    }
}
