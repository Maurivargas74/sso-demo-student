@extends('layouts.app')

@section('title', 'Admin')

@section('content')
    <div class="app-card p-4 p-lg-5 mb-4">
        <div class="row align-items-center g-4">
            <div class="col-lg-8">
                <span class="badge rounded-pill badge-soft px-3 py-2 mb-3">Administration</span>
                <h1 class="h3 fw-bold section-title mb-2">Admin modules</h1>
                <p class="text-app-muted mb-0">Choose a module to continue.</p>
            </div>
            <div class="col-lg-4 text-lg-end">
                <a href="{{ route('home') }}" class="btn btn-outline-dark">Home</a>
            </div>
        </div>
    </div>

    <div class="row g-4">
        @can('oauth.users.view')
            <div class="col-md-6 col-xl-4">
                <a class="app-card h-100 p-4 d-block text-decoration-none text-dark" href="{{ route('admin.users.index') }}">
                    <h2 class="h5 fw-semibold mb-2">Users</h2>
                    <p class="text-app-muted mb-3">Manage system users</p>
                    <span class="btn btn-sm btn-dark">Open module</span>
                </a>
            </div>
        @endcan

        @can('oauth.teams.view')
            <div class="col-md-6 col-xl-4">
                <a class="app-card h-100 p-4 d-block text-decoration-none text-dark" href="{{ route('admin.teams.index') }}">
                    <h2 class="h5 fw-semibold mb-2">Teams</h2>
                    <p class="text-app-muted mb-3">Manage teams</p>
                    <span class="btn btn-sm btn-dark">Open module</span>
                </a>
            </div>
        @endcan

        @can('oauth.roles.view')
            <div class="col-md-6 col-xl-4">
                <a class="app-card h-100 p-4 d-block text-decoration-none text-dark" href="{{ route('admin.roles.index') }}">
                    <h2 class="h5 fw-semibold mb-2">Roles</h2>
                    <p class="text-app-muted mb-3">Manage roles</p>
                    <span class="btn btn-sm btn-dark">Open module</span>
                </a>
            </div>
        @endcan

        @can('oauth.permissions.view')
            <div class="col-md-6 col-xl-4">
                <a class="app-card h-100 p-4 d-block text-decoration-none text-dark" href="{{ route('admin.permissions.index') }}">
                    <h2 class="h5 fw-semibold mb-2">Permissions</h2>
                    <p class="text-app-muted mb-3">Manage permissions</p>
                    <span class="btn btn-sm btn-dark">Open module</span>
                </a>
            </div>
        @endcan

        @can('oauth.clients.view')
            <div class="col-md-6 col-xl-4">
                <a class="app-card h-100 p-4 d-block text-decoration-none text-dark" href="{{ route('admin.oauth-clients.index') }}">
                    <h2 class="h5 fw-semibold mb-2">OAuth Clients</h2>
                    <p class="text-app-muted mb-3">Manage OAuth clients</p>
                    <span class="btn btn-sm btn-dark">Open module</span>
                </a>
            </div>
        @endcan
    </div>
@endsection
