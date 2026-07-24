@extends('layouts.auth')

@section('title', 'Login')

@section('content')
    <div class="text-center mb-4">
        <span class="badge rounded-pill badge-soft px-3 py-2 mb-3">Secure access</span>
        <h1 class="display-6 fw-semibold mb-2">{{ config('app.name') }}</h1>
        <p class="text-app-muted mb-0">Sign in to manage teams, users, roles, and OAuth clients.</p>
    </div>

    <div class="auth-card p-4 p-lg-5">
        @if ($errors->any())
            <div class="alert alert-danger border-0 shadow-sm mb-4" role="alert">
                <div class="fw-semibold mb-1">Authentication error</div>
                <ul class="mb-0 ps-3">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if (session('status'))
            <div class="alert alert-success border-0 shadow-sm mb-4" role="alert">
                {{ session('status') }}
            </div>
        @endif

        <form method="POST" action="{{ route('login') }}" class="vstack gap-3">
            @csrf

            <div>
                <label for="email" class="form-label fw-semibold">Email address</label>
                <input
                    type="email"
                    id="email"
                    name="email"
                    value="{{ old('email') }}"
                    required
                    autofocus
                    autocomplete="email"
                    class="form-control form-control-lg @error('email') is-invalid @enderror"
                    placeholder="you@example.com"
                >
                @error('email')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div>
                <label for="password" class="form-label fw-semibold">Password</label>
                <input
                    type="password"
                    id="password"
                    name="password"
                    required
                    autocomplete="current-password"
                    class="form-control form-control-lg @error('password') is-invalid @enderror"
                    placeholder="Enter your password"
                >
                @error('password')
                    <div class="invalid-feedback d-block">{{ $message }}</div>
                @enderror
            </div>

            <div class="d-flex align-items-center justify-content-between flex-wrap gap-3">
                <label class="form-check d-flex align-items-center gap-2 mb-0">
                    <input
                        type="checkbox"
                        name="remember"
                        class="form-check-input"
                        {{ old('remember') ? 'checked' : '' }}
                    >
                    <span class="form-check-label text-app-muted">Remember me</span>
                </label>

                @if (Route::has('password.request'))
                    <a href="{{ route('password.request') }}" class="link-primary text-decoration-none fw-semibold">
                        Forgot password?
                    </a>
                @endif
            </div>

            <button type="submit" class="btn btn-primary btn-lg w-100 mt-2">
                Sign in
            </button>
        </form>
    </div>

    <p class="text-center text-app-muted small mt-4 mb-0">
        &copy; {{ date('Y') }} {{ config('app.name') }}
    </p>
@endsection
