@extends('layouts.app')

@section('title', $module['title'])

@section('content')
    <div class="app-card p-4 p-lg-5 mb-4">
        <div class="d-flex flex-column flex-lg-row justify-content-between align-items-start align-items-lg-center gap-3">
            <div>
                <span class="badge rounded-pill badge-soft px-3 py-2 mb-3">{{ $module['title'] }}</span>
                <h1 class="h3 fw-bold section-title mb-2">{{ $module['description'] }}</h1>
                <p class="text-app-muted mb-0">Simple Blade CRUD.</p>
            </div>
            <div class="d-flex gap-2 flex-wrap">
                @can($module['permissionPrefix'].'.create')
                    <a href="{{ route('admin.'.$module['key'].'.create') }}" class="btn btn-dark">New record</a>
                    @if (isset($module['importRoute']))
                        <a href="{{ $module['importRoute'] }}" class="btn btn-outline-dark">Import JSON</a>
                    @endif
                @endcan
                <a href="{{ route('admin.dashboard') }}" class="btn btn-outline-dark">Back</a>
            </div>
        </div>
    </div>

    <div class="app-card p-4">
        <form method="GET" action="{{ route('admin.'.$module['key'].'.index') }}" class="row g-3 mb-4">
            <div class="col-12 col-lg-5">
                <label for="search" class="form-label fw-semibold">Search</label>
                <input type="search" id="search" name="search" class="form-control" value="{{ $search }}" placeholder="Search in {{ strtolower($module['title']) }}">
            </div>

            @foreach ($module['filters'] as $filter)
                <div class="col-12 col-lg-3">
                    <label for="{{ $filter['name'] }}" class="form-label fw-semibold">{{ $filter['label'] }}</label>
                    <select id="{{ $filter['name'] }}" name="{{ $filter['name'] }}" class="form-select">
                        <option value="">All</option>
                        @foreach (value($filter['options']) as $optionValue => $optionLabel)
                            <option value="{{ $optionValue }}" @selected(($filterValues[$filter['name']] ?? '') == $optionValue)>{{ $optionLabel }}</option>
                        @endforeach
                    </select>
                </div>
            @endforeach

            <div class="col-12 d-flex gap-2">
                <button type="submit" class="btn btn-dark">Apply</button>
                <a href="{{ route('admin.'.$module['key'].'.index') }}" class="btn btn-outline-dark">Reset</a>
            </div>
        </form>

        <div class="table-responsive">
            <table class="table align-middle mb-0">
                <thead>
                    <tr>
                        @foreach ($module['columns'] as $column)
                            <th scope="col" class="text-uppercase small text-app-muted">{{ $column['label'] }}</th>
                        @endforeach
                        <th scope="col" class="text-uppercase small text-app-muted text-end">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($records as $record)
                        <tr>
                            @foreach ($module['columns'] as $column)
                                <td>
                                    @php($value = data_get($record, $column['value']))
                                    @if (is_bool($value))
                                        <span class="badge {{ $value ? 'text-bg-success' : 'text-bg-secondary' }}">{{ $value ? 'Active' : 'Inactive' }}</span>
                                    @elseif (is_array($value))
                                        {{ implode(', ', $value) }}
                                    @else
                                        {{ $value }}
                                    @endif
                                </td>
                            @endforeach
                            <td class="text-end">
                                <div class="d-inline-flex gap-2">
                                    @can($module['permissionPrefix'].'.edit')
                                        <a href="{{ route('admin.'.$module['key'].'.edit', $record) }}" class="btn btn-sm btn-outline-dark">Edit</a>
                                    @endcan
                                    @if ($module['key'] === 'oauth-clients')
                                        @can($module['permissionPrefix'].'.edit')
                                            <form method="POST" action="{{ route('admin.oauth-clients.regenerate-secret', $record) }}" onsubmit="return confirm('Regenerate the client secret? The current secret will stop working immediately.')">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-outline-warning">Regenerate secret</button>
                                            </form>
                                        @endcan
                                    @endif
                                    @can($module['permissionPrefix'].'.delete')
                                        <form method="POST" action="{{ route('admin.'.$module['key'].'.destroy', $record) }}" onsubmit="return confirm('Delete this record?')">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">Delete</button>
                                        </form>
                                    @endcan
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="{{ count($module['columns']) + 1 }}" class="py-5 text-center text-app-muted">No records yet.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="mt-4">
            {{ $records->links() }}
        </div>
    </div>
@endsection
