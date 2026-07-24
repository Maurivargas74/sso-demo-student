<?php

namespace App\Http\Controllers\Admin;

use App\Http\Requests\Admin\OAuthClients\StoreOAuthClientRequest;
use App\Http\Requests\Admin\OAuthClients\UpdateOAuthClientRequest;
use App\Services\OAuthClientService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Laravel\Passport\Client;

class OAuthClientsController
{
    public function __construct(
        private readonly OAuthClientService $service
    ) {}

    public function index(Request $request): View
    {
        abort_unless($request->user()->can('oauth.clients.view'), 403);

        $search = $request->string('search')->toString();

        return view('admin.modules.index', [
            'module' => [
                'key' => 'oauth-clients',
                'permissionPrefix' => 'oauth.clients',
                'title' => 'OAuth Clients',
                'description' => 'Manage OAuth clients',
                'columns' => [
                    ['label' => 'Client ID', 'value' => 'id'],
                    ['label' => 'Name', 'value' => 'name'],
                    ['label' => 'Allowed Callback URLs', 'value' => 'redirect_uris'],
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
        abort_unless($request->user()->can('oauth.clients.create'), 403);

        return view('admin.modules.form', [
            'module' => ['key' => 'oauth-clients', 'permissionPrefix' => 'oauth.clients', 'title' => 'OAuth Clients', 'description' => 'Manage OAuth clients'],
            'record' => null,
            'formState' => $this->buildFormState(null),
        ]);
    }

    public function store(StoreOAuthClientRequest $request): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.clients.create'), 403);

        $client = $this->service->store($request->validated());

        return redirect()
            ->route('admin.oauth-clients.created', $client)
            ->with('status', 'OAuth client created successfully.')
            ->with('oauth_client_secret', $client->plain_secret);
    }

    public function created(Request $request, string $record): View
    {
        abort_unless($request->user()->can('oauth.clients.create'), 403);

        return view('admin.oauth-clients.created', [
            'record' => $this->service->findOrFail($record),
            'secret' => session('oauth_client_secret'),
        ]);
    }

    public function edit(Request $request, string $record): View
    {
        abort_unless($request->user()->can('oauth.clients.edit'), 403);

        $found = $this->service->findOrFail($record);

        return view('admin.modules.form', [
            'module' => ['key' => 'oauth-clients', 'permissionPrefix' => 'oauth.clients', 'title' => 'OAuth Clients', 'description' => 'Manage OAuth clients'],
            'record' => $found,
            'formState' => $this->buildFormState($found),
        ]);
    }

    public function update(UpdateOAuthClientRequest $request, string $record): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.clients.edit'), 403);

        $this->service->update($this->service->findOrFail($record), $request->validated());

        return redirect()
            ->route('admin.oauth-clients.index')
            ->with('status', 'Record updated successfully.');
    }

    public function regenerateSecret(Request $request, string $record): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.clients.edit'), 403);

        $client = $this->service->regenerateSecret($this->service->findOrFail($record));

        return redirect()
            ->route('admin.oauth-clients.regenerated', $client)
            ->with('status', 'OAuth client secret regenerated successfully.')
            ->with('oauth_client_secret', $client->plain_secret);
    }

    public function regenerated(Request $request, string $record): View
    {
        abort_unless($request->user()->can('oauth.clients.edit'), 403);

        return view('admin.oauth-clients.regenerated', [
            'record' => $this->service->findOrFail($record),
            'secret' => session('oauth_client_secret'),
        ]);
    }

    public function destroy(Request $request, string $record): RedirectResponse
    {
        abort_unless($request->user()->can('oauth.clients.delete'), 403);

        $this->service->delete($this->service->findOrFail($record));

        return redirect()
            ->route('admin.oauth-clients.index')
            ->with('status', 'Record deleted successfully.');
    }

    private function buildFormState(?Client $record): array
    {
        return [
            'action' => $record
                ? route('admin.oauth-clients.update', $record)
                : route('admin.oauth-clients.store'),
            'method' => $record ? 'PUT' : 'POST',
            'fields' => [
                ['name' => 'name',            'label' => 'Name',                  'type' => 'text',     'value' => $record?->name ?? '',                            'help' => ''],
                ['name' => 'system_prefix',   'label' => 'System Prefix',         'type' => 'text',     'value' => $record?->system_prefix ?? '',                   'help' => 'Permission prefix (e.g. academico). Permissions must match prefix.module.action.'],
                ['name' => 'redirect_uris',   'label' => 'Allowed Callback URLs', 'type' => 'textarea', 'value' => implode(PHP_EOL, $record?->redirect_uris ?? []), 'help' => 'One callback URL per line.'],
                ['name' => 'webhook_url',     'label' => 'Webhook URL',           'type' => 'text',     'value' => $record?->webhook_url ?? '',                     'help' => 'URL to receive authorization.updated webhooks. Leave empty to disable.'],
            ],
        ];
    }
}
