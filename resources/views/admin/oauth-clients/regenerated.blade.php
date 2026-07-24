@extends('layouts.app')

@section('title', 'OAuth Clients')

@section('content')
    <div class="app-card p-4 p-lg-5 mb-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center gap-3">
            <div>
                <span class="badge rounded-pill badge-soft px-3 py-2 mb-3">OAuth Clients</span>
                <h1 class="h3 fw-bold section-title mb-2">OAuth client secret regenerated</h1>
                <p class="text-app-muted mb-0">Copy the new secret now. It will not be shown again.</p>
            </div>
            <a href="{{ route('admin.oauth-clients.index') }}" class="btn btn-outline-dark">Back to list</a>
        </div>
    </div>

    <div class="app-card p-4 p-lg-5">
        <div class="row g-4">
            <div class="col-12">
                <label class="form-label fw-semibold" for="client_id">Client ID</label>
                <input id="client_id" class="form-control font-monospace" type="text" value="{{ $record->id }}" readonly>
            </div>

            <div class="col-12">
                <label class="form-label fw-semibold" for="client_secret">Client Secret</label>
                <input id="client_secret" class="form-control font-monospace" type="text" value="{{ $secret ?? 'Secret no longer available' }}" readonly>
                <div class="form-text">For security, Passport only exposes this secret immediately after regeneration.</div>
            </div>

            <div class="col-12">
                <label class="form-label fw-semibold" for="callback_urls">Allowed Callback URLs</label>
                <textarea id="callback_urls" class="form-control font-monospace" rows="5" readonly>{{ implode(PHP_EOL, $record->redirect_uris) }}</textarea>
            </div>

            <div class="col-12 d-flex justify-content-end gap-2">
                <a href="{{ route('admin.oauth-clients.edit', $record) }}" class="btn btn-outline-dark">Edit client</a>
                <a href="{{ route('admin.oauth-clients.index') }}" class="btn btn-dark">Back to list</a>
            </div>
        </div>
    </div>
@endsection
