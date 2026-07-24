<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\Permissions\StorePermissionRequest;
use App\Http\Requests\Admin\Permissions\UpdatePermissionRequest;
use App\Services\PermissionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Spatie\Permission\Models\Permission;

class PermissionsController
{
    public function __construct(
        private readonly PermissionService $service
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('oauth.permissions.view'), 403);

        $search = $request->string('search')->toString();
        $clientId = $request->string('client_id')->toString();

        $filters = array_filter([
            'client_id' => $clientId ?: null,
        ]);

        return view('admin.modules.index', [
            'module' => [
                'key' => 'permissions',
                'permissionPrefix' => 'oauth.permissions',
                'title' => 'Permissions',
                'description' => 'Manage permissions',
                'importRoute' => route('admin.permissions.import'),
                'columns' => [
                    ['label' => 'Name', 'value' => 'name'],
                    ['label' => 'Guard', 'value' => 'guard_name'],
                ],
                'filters' => [
                    [
                        'name' => 'client_id',
                        'label' => 'System (OAuth Client)',
                        'options' => $this->service->getClientsWithPrefixes()
                            ->mapWithKeys(fn ($client) => [$client->id => $client->name.' ('.$client->system_prefix.')'])
                            ->all(),
                    ],
                ],
            ],
            'records' => $this->service->paginate($filters, $search),
            'search' => $search,
            'filterValues' => ['client_id' => $clientId],
        ]);
    }

    public function create(Request $request): View
    {
        abort_unless($request->user()->can('oauth.permissions.create'), 403);

        return view('admin.modules.form', [
            'module' => ['key' => 'permissions', 'permissionPrefix' => 'oauth.permissions', 'title' => 'Permissions', 'description' => 'Manage permissions'],
            'record' => null,
            'formState' => $this->buildFormState(null),
        ]);
    }

    public function store(StorePermissionRequest $request): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.permissions.create'), 403);

        $this->service->store($request->validated());

        return redirect()
            ->route('admin.permissions.index')
            ->with('status', 'Record created successfully.');
    }

    public function edit(Request $request, string $record): View
    {
        abort_unless($request->user()->can('oauth.permissions.edit'), 403);

        $found = $this->service->findOrFail($record);

        return view('admin.modules.form', [
            'module' => ['key' => 'permissions', 'permissionPrefix' => 'oauth.permissions', 'title' => 'Permissions', 'description' => 'Manage permissions'],
            'record' => $found,
            'formState' => $this->buildFormState($found),
        ]);
    }

    public function update(UpdatePermissionRequest $request, string $record): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.permissions.edit'), 403);

        $this->service->update($this->service->findOrFail($record), $request->validated());

        return redirect()
            ->route('admin.permissions.index')
            ->with('status', 'Record updated successfully.');
    }

    public function destroy(Request $request, string $record): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.permissions.delete'), 403);

        $this->service->delete($this->service->findOrFail($record));

        return redirect()
            ->route('admin.permissions.index')
            ->with('status', 'Record deleted successfully.');
    }

    public function import(Request $request): View
    {
        abort_unless($request->user()->can('oauth.permissions.create'), 403);

        return view('admin.permissions.import', [
            'module' => ['key' => 'permissions', 'permissionPrefix' => 'oauth.permissions', 'title' => 'Permissions', 'description' => 'Import permissions'],
            'clients' => $this->service->getClientsWithPrefixes(),
            'imported' => session('imported'),
        ]);
    }

    public function importStore(Request $request): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.permissions.create'), 403);

        $request->validate([
            'permissions_file' => ['required', 'file', 'mimes:json,txt', 'max:10240'],
            'client_id' => ['nullable', 'string', 'exists:oauth_clients,id'],
        ]);

        $file = $request->file('permissions_file');
        $content = $file->getContent();
        $names = json_decode($content, true);

        if (! is_array($names)) {
            return back()->withErrors(['permissions_file' => 'The JSON file must contain an array of permission names.'])->withInput();
        }

        $clientId = $request->input('client_id') ?: null;
        $result = $this->service->importFromJson($names, clientId: $clientId);

        return redirect()
            ->route('admin.permissions.import')
            ->with('imported', $result)
            ->with('status', "Import complete: {$result['created']} created, {$result['skipped']} skipped.");
    }

    private function buildFormState(?Permission $record): array
    {
        return [
            'action' => $record
                ? route('admin.permissions.update', $record)
                : route('admin.permissions.store'),
            'method' => $record ? 'PUT' : 'POST',
            'fields' => [
                ['name' => 'name',       'label' => 'Name',       'type' => 'text', 'value' => $record?->name ?? '',       'help' => ''],
                ['name' => 'guard_name', 'label' => 'Guard name', 'type' => 'text', 'value' => $record?->guard_name ?? 'web', 'help' => ''],
            ],
        ];
    }
}
