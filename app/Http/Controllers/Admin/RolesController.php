<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\Roles\StoreRoleRequest;
use App\Http\Requests\Admin\Roles\UpdateRoleRequest;
use App\Services\RoleService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Role;

class RolesController
{
    public function __construct(
        private readonly RoleService $service
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('oauth.roles.view'), 403);

        $search = $request->string('search')->toString();

        return view('admin.modules.index', [
            'module' => [
                'key' => 'roles',
                'permissionPrefix' => 'oauth.roles',
                'title' => 'Roles',
                'description' => 'Manage roles',
                'columns' => [
                    ['label' => 'Name', 'value' => 'name'],
                    ['label' => 'Guard', 'value' => 'guard_name'],
                ],
                'filters' => [],
            ],
            'records' => $this->service->paginate([], $search),
            'search' => $search,
            'filterValues' => [],
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('oauth.roles.create'), 403);

        $options = $this->service->formState();

        return view('admin.modules.form', [
            'module' => ['key' => 'roles', 'permissionPrefix' => 'oauth.roles', 'title' => 'Roles', 'description' => 'Manage roles'],
            'record' => null,
            'formState' => $this->buildFormState(null, $options),
        ]);
    }

    public function store(StoreRoleRequest $request): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.roles.create'), 403);

        $this->service->store($request->validated());

        return redirect()
            ->route('admin.roles.index')
            ->with('status', 'Record created successfully.');
    }

    public function edit(Request $request, string $record): View
    {
        abort_unless($request->user()->can('oauth.roles.edit'), 403);

        $found = $this->service->findOrFail($record);
        $options = $this->service->formState();

        return view('admin.modules.form', [
            'module' => ['key' => 'roles', 'permissionPrefix' => 'oauth.roles', 'title' => 'Roles', 'description' => 'Manage roles'],
            'record' => $found,
            'formState' => $this->buildFormState($found, $options),
        ]);
    }

    public function update(UpdateRoleRequest $request, string $record): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.roles.edit'), 403);

        $this->service->update($this->service->findOrFail($record), $request->validated());

        return redirect()
            ->route('admin.roles.index')
            ->with('status', 'Record updated successfully.');
    }

    public function destroy(Request $request, string $record): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.roles.delete'), 403);

        $this->service->delete($this->service->findOrFail($record));

        return redirect()
            ->route('admin.roles.index')
            ->with('status', 'Record deleted successfully.');
    }

    /** @param array<string, mixed> $options */
    private function buildFormState(?Role $record, array $options): array
    {
        $teamOptions = $options['teams']->pluck('name', 'id')->all();
        $permissionOptions = $options['permissions']->pluck('name', 'id')->all();

        return [
            'action' => $record
                ? route('admin.roles.update', $record)
                : route('admin.roles.store'),
            'method' => $record ? 'PUT' : 'POST',
            'fields' => [
                ['name' => 'name',           'label' => 'Name',        'type' => 'text',        'value' => $record?->name ?? '',       'help' => ''],
                ['name' => 'guard_name',     'label' => 'Guard',       'type' => 'text',        'value' => $record?->guard_name ?? 'web', 'help' => ''],
                ['name' => 'team_id',        'label' => 'Team',        'type' => 'select',      'value' => $record?->team_id ?? '',    'options' => $teamOptions, 'help' => ''],
                ['name' => 'permission_ids', 'label' => 'Permissions', 'type' => 'multiselect', 'value' => $record?->permissions->pluck('id')->all() ?? [], 'options' => $permissionOptions, 'help' => ''],
            ],
        ];
    }
}
