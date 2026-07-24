@extends('layouts.app')

@section('title', $module['title'])

@section('content')
    <div class="app-card p-4 p-lg-5 mb-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center gap-3">
            <div>
                <span class="badge rounded-pill badge-soft px-3 py-2 mb-3">{{ $module['title'] }}</span>
                <h1 class="h3 fw-bold section-title mb-2">Import permissions from JSON</h1>
                <p class="text-app-muted mb-0">Upload a JSON file containing an array of permission names.</p>
            </div>
            <a href="{{ route('admin.permissions.index') }}" class="btn btn-outline-dark">Back to list</a>
        </div>
    </div>

    @if ($imported)
        <div class="app-card p-4 p-lg-5 mb-4">
            <h5 class="fw-bold mb-3">Import results</h5>
            <div class="row g-3">
                <div class="col-auto">
                    <span class="badge text-bg-success fs-6">{{ $imported['created'] }} created</span>
                </div>
                <div class="col-auto">
                    <span class="badge text-bg-secondary fs-6">{{ $imported['skipped'] }} skipped</span>
                </div>
            </div>
            @if (! empty($imported['created_names']))
                <div class="mt-3">
                    <p class="fw-semibold mb-2">Created permissions:</p>
                    <div class="d-flex flex-wrap gap-2">
                        @foreach ($imported['created_names'] as $name)
                            <span class="badge text-bg-light border">{{ $name }}</span>
                        @endforeach
                    </div>
                </div>
            @endif
        </div>
    @endif

    <div class="app-card p-4 p-lg-5">
        <form method="POST" action="{{ route('admin.permissions.import-store') }}" enctype="multipart/form-data" class="row g-4">
            @csrf

            <div class="col-12">
                <label for="permissions_file" class="form-label fw-semibold">JSON file</label>
                <input
                    type="file"
                    class="form-control @error('permissions_file') is-invalid @enderror"
                    id="permissions_file"
                    name="permissions_file"
                    accept=".json,.txt"
                    required
                >
                <div class="form-text">File must contain a JSON array of permission name strings, e.g. <code>["system.module.action", "system.module.action2"]</code></div>
                @error('permissions_file')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-12 col-lg-6">
                <label for="client_id" class="form-label fw-semibold">Filter by system (OAuth Client)</label>
                <select class="form-select @error('client_id') is-invalid @enderror" id="client_id" name="client_id">
                    <option value="">No filter - import all permissions</option>
                    @foreach ($clients as $client)
                        <option value="{{ $client->id }}" @selected(old('client_id') == $client->id)>{{ $client->name }} ({{ $client->system_prefix }})</option>
                    @endforeach
                </select>
                <div class="form-text">If selected, only permissions matching <code>{system_prefix}.*</code> will be imported.</div>
                @error('client_id')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="col-12 d-flex justify-content-end gap-2">
                <a href="{{ route('admin.permissions.index') }}" class="btn btn-outline-dark">Cancel</a>
                <button type="submit" class="btn btn-dark">Import permissions</button>
            </div>
        </form>
    </div>
@endsection
