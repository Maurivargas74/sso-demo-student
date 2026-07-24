<?php

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Http\Middleware\ValidateCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;

uses(RefreshDatabase::class);

it('shows a team selector for direct permissions limited to user teams', function () {
    [$admin, $adminTeam] = makeAdminUser(['oauth.users.view', 'oauth.users.edit']);

    $otherTeam = Team::query()->create([
        'name' => 'Other Team',
        'slug' => 'other-team-'.str()->random(6),
        'is_active' => true,
    ]);

    $targetUser = User::factory()->create([
        'name' => 'Target User',
        'email' => 'target@example.com',
    ]);
    $targetUser->teams()->attach($adminTeam->id);

    $this->actingAs($admin)
        ->withSession(['current_team_id' => $adminTeam->id])
        ->get('/admin/users/'.$targetUser->id.'/edit')
        ->assertSuccessful()
        ->assertSee('Permission team')
        ->assertSee('permission_team_id')
        ->assertSee('permission_ids[]')
        ->assertSee($adminTeam->name)
        ->assertDontSee('>'.$otherTeam->name.'</option>');
});

it('requires a team when direct permissions are selected', function () {
    [$admin, $adminTeam] = makeAdminUser(['oauth.users.view', 'oauth.users.edit']);

    $targetUser = User::factory()->create([
        'name' => 'Target User',
        'email' => 'target@example.com',
    ]);
    $targetUser->teams()->attach($adminTeam->id);

    $permission = Permission::create(['name' => 'sample.permission', 'guard_name' => 'web']);

    $this->actingAs($admin)
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(['current_team_id' => $adminTeam->id])
        ->put('/admin/users/'.$targetUser->id, [
            'name' => 'Target User',
            'email' => 'target@example.com',
            'permission_ids' => [(string) $permission->id],
        ])
        ->assertInvalid(['permission_team_id']);
});

it('assigns direct permissions within the selected team', function () {
    [$admin, $adminTeam] = makeAdminUser(['oauth.users.view', 'oauth.users.edit']);

    $targetUser = User::factory()->create([
        'name' => 'Target User',
        'email' => 'target@example.com',
    ]);
    $targetUser->teams()->attach($adminTeam->id);

    $permission = Permission::create(['name' => 'sample.permission', 'guard_name' => 'web']);

    $this->actingAs($admin)
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(['current_team_id' => $adminTeam->id])
        ->put('/admin/users/'.$targetUser->id, [
            'name' => 'Target User',
            'email' => 'target@example.com',
            'permission_team_id' => (string) $adminTeam->id,
            'permission_ids' => [(string) $permission->id],
        ])
        ->assertRedirect('/admin/users');

    $columnNames = config('permission.column_names');

    expect(DB::table(config('permission.table_names.model_has_permissions'))
        ->where('model_type', User::class)
        ->where($columnNames['model_morph_key'], $targetUser->id)
        ->where('team_id', $adminTeam->id)
        ->where('permission_id', $permission->id)
        ->exists())->toBeTrue();
});

it('requires a team when creating a user with direct permissions', function () {
    [$admin, $adminTeam] = makeAdminUser(['oauth.users.view', 'oauth.users.create']);

    $permission = Permission::create(['name' => 'sample.permission', 'guard_name' => 'web']);

    $this->actingAs($admin)
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(['current_team_id' => $adminTeam->id])
        ->post('/admin/users', [
            'name' => 'New User',
            'email' => 'new@example.com',
            'password' => 'password123',
            'is_active' => true,
            'team_ids' => [(string) $adminTeam->id],
            'permission_ids' => [(string) $permission->id],
        ])
        ->assertInvalid(['permission_team_id']);
});

it('loads existing direct permissions for the team they belong to', function () {
    [$admin, $adminTeam] = makeAdminUser(['oauth.users.view', 'oauth.users.edit']);

    $targetUser = User::factory()->create([
        'name' => 'Target User',
        'email' => 'target@example.com',
    ]);
    $targetUser->teams()->attach($adminTeam->id);

    $permission = Permission::create(['name' => 'sample.permission', 'guard_name' => 'web']);

    setPermissionsTeamId($adminTeam->id);
    $targetUser->syncPermissions([$permission->id]);
    setPermissionsTeamId(null);

    $this->actingAs($admin)
        ->withSession(['current_team_id' => $adminTeam->id])
        ->get('/admin/users/'.$targetUser->id.'/edit')
        ->assertSuccessful()
        ->assertSee('value="'.$adminTeam->id.'"', false)
        ->assertSee('value="'.$permission->id.'"', false);
});

it('handles string role ids from form submission correctly', function () {
    [$admin, $adminTeam] = makeAdminUser(['oauth.users.view', 'oauth.users.edit']);

    $role = Role::create(['name' => 'test-role', 'guard_name' => 'web', 'team_id' => $adminTeam->id]);

    $targetUser = User::factory()->create([
        'name' => 'Target User',
        'email' => 'target@example.com',
    ]);
    $targetUser->teams()->attach($adminTeam->id);

    setPermissionsTeamId($adminTeam->id);
    $targetUser->assignRole($role);
    setPermissionsTeamId(null);

    $this->actingAs($admin)
        ->withoutMiddleware(ValidateCsrfToken::class)
        ->withSession(['current_team_id' => $adminTeam->id])
        ->put('/admin/users/'.$targetUser->id, [
            'name' => 'Target User',
            'email' => 'target@example.com',
            'team_ids' => [(string) $adminTeam->id],
            'role_ids' => [(string) $role->id],
        ])
        ->assertRedirect('/admin/users');

    setPermissionsTeamId($adminTeam->id);
    expect($targetUser->fresh()->hasRole($role))->toBeTrue();
    setPermissionsTeamId(null);
});
