<?php

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('redirects guests to the login page from the home page', function () {
    $this->get('/')->assertRedirect(route('login'));
});

it('redirects authenticated users from home to admin dashboard', function () {
    $user = User::factory()->create();

    $this->actingAs($user)
        ->get('/')
        ->assertRedirect(route('admin.dashboard'));
});

it('renders the admin page for authenticated users', function () {
    [$user, $team] = makeAdminUser(['oauth.users.view']);

    $this->actingAs($user)
        ->withSession(['current_team_id' => $team->id])
        ->get('/admin')
        ->assertSuccessful()
        ->assertSee('Admin modules');
});

it('renders an admin module page for authenticated users', function () {
    [$user, $team] = makeAdminUser(['oauth.users.view']);

    $this->actingAs($user)
        ->withSession(['current_team_id' => $team->id])
        ->get('/admin/users')
        ->assertSuccessful()
        ->assertSee('Users');
});

it('shows oauth clients in modules and navigation when permitted', function () {
    [$user, $team] = makeAdminUser(['oauth.clients.view']);

    $this->actingAs($user)
        ->withSession(['current_team_id' => $team->id])
        ->get('/admin')
        ->assertSuccessful()
        ->assertSee('OAuth Clients')
        ->assertSee(route('admin.oauth-clients.index'), false);
});
