<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\Teams\StoreTeamRequest;
use App\Http\Requests\Admin\Teams\UpdateTeamRequest;
use App\Models\Team;
use App\Services\TeamService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class TeamsController
{
    public function __construct(
        private readonly TeamService $service
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('oauth.teams.view'), 403);

        $search = $request->string('search')->toString();
        $filters = $request->only(['is_active']);

        return view('admin.modules.index', [
            'module' => [
                'key' => 'teams',
                'permissionPrefix' => 'oauth.teams',
                'title' => 'Teams',
                'description' => 'Manage teams',
                'columns' => [
                    ['label' => 'Name', 'value' => 'name'],
                    ['label' => 'Slug', 'value' => 'slug'],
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
        abort_unless($request->user()->can('oauth.teams.create'), 403);

        return view('admin.modules.form', [
            'module' => ['key' => 'teams', 'permissionPrefix' => 'oauth.teams', 'title' => 'Teams', 'description' => 'Manage teams'],
            'record' => null,
            'formState' => $this->buildFormState(null),
        ]);
    }

    public function store(StoreTeamRequest $request): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.teams.create'), 403);

        $this->service->store($request->validated());

        return redirect()
            ->route('admin.teams.index')
            ->with('status', 'Record created successfully.');
    }

    public function edit(Request $request, string $record): View
    {
        abort_unless($request->user()->can('oauth.teams.edit'), 403);

        $found = $this->service->findOrFail($record);

        return view('admin.modules.form', [
            'module' => ['key' => 'teams', 'permissionPrefix' => 'oauth.teams', 'title' => 'Teams', 'description' => 'Manage teams'],
            'record' => $found,
            'formState' => $this->buildFormState($found),
        ]);
    }

    public function update(UpdateTeamRequest $request, string $record): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.teams.edit'), 403);

        $this->service->update($this->service->findOrFail($record), $request->validated());

        return redirect()
            ->route('admin.teams.index')
            ->with('status', 'Record updated successfully.');
    }

    public function destroy(Request $request, string $record): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.teams.delete'), 403);

        $this->service->delete($this->service->findOrFail($record));

        return redirect()
            ->route('admin.teams.index')
            ->with('status', 'Record deleted successfully.');
    }

    private function buildFormState(?Team $record): array
    {
        return [
            'action' => $record
                ? route('admin.teams.update', $record)
                : route('admin.teams.store'),
            'method' => $record ? 'PUT' : 'POST',
            'fields' => [
                ['name' => 'name',      'label' => 'Name',   'type' => 'text',     'value' => $record?->name ?? '',      'help' => ''],
                ['name' => 'slug',      'label' => 'Slug',   'type' => 'text',     'value' => $record?->slug ?? '',      'help' => ''],
                ['name' => 'is_active', 'label' => 'Active', 'type' => 'checkbox', 'value' => $record?->is_active ?? true, 'help' => ''],
            ],
        ];
    }
}
