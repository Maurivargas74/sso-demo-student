@extends('layouts.auth')

@section('title', 'Authorization Request')

@section('content')
    <div class="auth-card overflow-hidden">
        <div class="hero-banner p-4 p-lg-5 text-center">
            <span class="badge rounded-pill bg-white text-dark mb-3">OAuth consent</span>
            <h1 class="display-6 fw-semibold mb-2">Authorization request</h1>
            <p class="mb-0">{{ $client->name }} is requesting access to your account.</p>
        </div>

        <div class="p-4 p-lg-5">
            @if (auth()->check())
                <div class="rounded-4 p-3 p-lg-4 mb-4" style="background: rgba(15, 76, 129, 0.05); border: 1px solid rgba(15, 76, 129, 0.12);">
                    <div class="small text-app-muted mb-2">Signed in as</div>
                    <div class="d-flex align-items-center gap-3">
                        <div class="rounded-circle d-inline-flex align-items-center justify-content-center text-white fw-semibold" style="width: 3rem; height: 3rem; background: linear-gradient(135deg, #0f4c81, #d97706);">
                            {{ strtoupper(substr(auth()->user()->name, 0, 1)) }}
                        </div>
                        <div>
                            <div class="fw-semibold">{{ auth()->user()->name }}</div>
                            <div class="text-app-muted small">{{ auth()->user()->email }}</div>
                        </div>
                    </div>
                </div>
            @endif

            @if (count($scopes) > 0)
                <div class="mb-4">
                    <h2 class="h6 fw-semibold mb-3">This application will be able to:</h2>
                    <div class="vstack gap-2">
                        @foreach ($scopes as $scope)
                            <div class="d-flex align-items-start gap-2 rounded-3 p-2" style="background: rgba(15, 23, 42, 0.03);">
                                <span class="badge rounded-pill text-bg-success mt-1">OK</span>
                                <span class="small">{{ $scope->description }}</span>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <form method="POST" action="{{ route('passport.authorizations.approve') }}" class="vstack gap-3">
                @csrf
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->id }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">

                <button type="submit" class="btn btn-primary btn-lg w-100">Authorize</button>
            </form>

            <form method="POST" action="{{ route('passport.authorizations.deny') }}" class="mt-3">
                @csrf
                @method('DELETE')
                <input type="hidden" name="state" value="{{ $request->state }}">
                <input type="hidden" name="client_id" value="{{ $client->id }}">
                <input type="hidden" name="auth_token" value="{{ $authToken }}">

                <button type="submit" class="btn btn-outline-secondary btn-lg w-100">Cancel</button>
            </form>

            <p class="small text-app-muted text-center mt-4 mb-0">
                By authorizing, you allow this application to access your account according to the permissions listed above.
            </p>
        </div>
    </div>
@endsection
