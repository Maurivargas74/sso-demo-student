<?php

use App\Models\Team;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/*
|--------------------------------------------------------------------------
| Test Case
|--------------------------------------------------------------------------
|
| The closure you provide to your test functions is always bound to a specific PHPUnit test
| case class. By default, that class is "PHPUnit\Framework\TestCase". Of course, you may
| need to change it using the "pest()" function to bind a different classes or traits.
|
*/

pest()->extend(TestCase::class)
 // ->use(RefreshDatabase::class)
    ->in('Feature');

/*
|--------------------------------------------------------------------------
| Expectations
|--------------------------------------------------------------------------
|
| When you're writing tests, you often need to check that values meet certain conditions. The
| "expect()" function gives you access to a set of "expectations" methods that you can use
| to assert different things. Of course, you may extend the Expectation API at any time.
|
*/

expect()->extend('toBeOne', function () {
    return $this->toBe(1);
});

/*
|--------------------------------------------------------------------------
| Functions
|--------------------------------------------------------------------------
|
| While Pest is very powerful out-of-the-box, you may have some testing code specific to your
| project that you don't want to repeat in every file. Here you can also expose helpers as
| global functions to help you to reduce the number of lines of code in your test files.
|
*/

function something()
{
    // ..
}

/**
 * @param  array<int, string>  $permissions
 * @return array{0: User, 1: Team}
 */
function makeAdminUser(array $permissions = ['oauth.users.view', 'oauth.users.create', 'oauth.users.edit', 'oauth.users.delete']): array
{
    $team = Team::query()->create([
        'name' => 'Admin Team',
        'slug' => 'admin-team-'.str()->random(6),
        'is_active' => true,
    ]);

    $previousTeamId = getPermissionsTeamId();

    foreach ($permissions as $permission) {
        Permission::firstOrCreate([
            'name' => $permission,
            'guard_name' => 'web',
        ]);
    }

    setPermissionsTeamId($team->id);

    $role = Role::query()->create([
        'name' => 'admin',
        'team_id' => $team->id,
        'guard_name' => 'web',
    ]);
    $role->syncPermissions($permissions);

    $user = User::factory()->create([
        'is_active' => true,
    ]);
    $user->teams()->attach($team->id);
    $user->syncRoles([$role]);

    setPermissionsTeamId($previousTeamId);

    return [$user, $team];
}
