<?php

use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

it('searches and filters users in the admin list', function () {
    [$admin, $team] = makeAdminUser(['oauth.users.view']);

    User::factory()->create([
        'name' => 'Alice Example',
        'email' => 'alice@example.com',
        'is_active' => true,
    ])->teams()->attach($team->id);

    User::factory()->create([
        'name' => 'Bob Example',
        'email' => 'bob@example.com',
        'is_active' => false,
    ])->teams()->attach($team->id);

    $this->actingAs($admin)
        ->withSession(['current_team_id' => $team->id])
        ->get('/admin/users?search=Alice&status=active&team_id='.$team->id)
        ->assertSuccessful()
        ->assertSee('Alice Example')
        ->assertDontSee('Bob Example');
});

it('blocks create and delete actions without the corresponding permissions', function () {
    [$admin, $team] = makeAdminUser(['oauth.users.view']);

    $targetUser = User::factory()->create([
        'name' => 'Target User',
        'email' => 'target@example.com',
        'is_active' => true,
    ]);
    $targetUser->teams()->attach($team->id);

    $this->actingAs($admin)
        ->withSession(['current_team_id' => $team->id])
        ->get('/admin/users/create')
        ->assertForbidden();

    $this->actingAs($admin)
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(['current_team_id' => $team->id])
        ->delete('/admin/users/'.$targetUser->id)
        ->assertForbidden();
});
