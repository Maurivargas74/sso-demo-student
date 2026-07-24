<?php

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Passport\Passport;

uses(RefreshDatabase::class);

it('switches the current team for an authenticated user', function () {
    $user = User::factory()->create();
    $team = Team::query()->create([
        'name' => 'Sales',
        'slug' => 'sales',
        'is_active' => true,
    ]);
    $user->teams()->attach($team->id);

    Passport::actingAs($user);

    $response = $this->postJson('/api/me/switch-team', [
        'team_slug' => 'sales',
    ]);

    $response
        ->assertOk()
        ->assertJson([
            'message' => 'Team switched successfully.',
            'data' => [
                'team' => 'sales',
                'team_name' => 'Sales',
            ],
        ])
        ->assertSessionHas('current_team_id', $team->id);
});

it('prevents switching to a team the user does not belong to', function () {
    $user = User::factory()->create();
    $team = Team::query()->create([
        'name' => 'Sales',
        'slug' => 'sales',
        'is_active' => true,
    ]);

    Passport::actingAs($user);

    $this->postJson('/api/me/switch-team', [
        'team_slug' => 'sales',
    ])
        ->assertForbidden()
        ->assertJson([
            'message' => 'User does not belong to the specified team.',
            'error' => 'team_access_denied',
        ]);
});

it('prevents switching to an inactive team', function () {
    $user = User::factory()->create();
    $team = Team::query()->create([
        'name' => 'Sales',
        'slug' => 'sales',
        'is_active' => false,
    ]);
    $user->teams()->attach($team->id);

    Passport::actingAs($user);

    $this->postJson('/api/me/switch-team', [
        'team_slug' => 'sales',
    ])
        ->assertForbidden()
        ->assertJson([
            'message' => 'Team is not active.',
            'error' => 'team_access_denied',
        ]);
});

it('requires a team slug', function () {
    $user = User::factory()->create();

    Passport::actingAs($user);

    $this->postJson('/api/me/switch-team', [])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['team_slug']);
});

it('rejects a non existing team slug', function () {
    $user = User::factory()->create();

    Passport::actingAs($user);

    $this->postJson('/api/me/switch-team', [
        'team_slug' => 'missing-team',
    ])
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['team_slug']);
});

it('requires authentication', function () {
    Team::query()->create([
        'name' => 'Sales',
        'slug' => 'sales',
        'is_active' => true,
    ]);

    $this->postJson('/api/me/switch-team', [
        'team_slug' => 'sales',
    ])
        ->assertUnauthorized();
});
