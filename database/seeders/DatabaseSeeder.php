<?php

namespace Database\Seeders;

use App\Models\Team;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Role;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        $this->call(RolePermissionSeeder::class);

        $this->seedUsers();
    }

    private function seedUsers(): void
    {
        $adminTeam = Team::query()->where('slug', 'admin-team')->firstOrFail();
        $devTeam = Team::query()->where('slug', 'dev-team')->firstOrFail();

        setPermissionsTeamId($adminTeam->id);
        $adminRole = Role::query()->where('name', 'admin')->where('team_id', $adminTeam->id)->firstOrFail();
        $userRole = Role::query()->where('name', 'user')->where('team_id', $adminTeam->id)->firstOrFail();

        $adminUser = User::firstOrCreate(
            ['email' => 'admin@example.com'],
            ['name' => 'Admin User', 'password' => 'password', 'is_active' => true]
        );
        $adminUser->teams()->syncWithoutDetaching([$adminTeam->id]);
        $adminUser->syncRoles([$adminRole]);

        $testUser = User::firstOrCreate(
            ['email' => 'test@example.com'],
            ['name' => 'Test User', 'password' => 'password', 'is_active' => true]
        );
        $testUser->teams()->syncWithoutDetaching([$adminTeam->id]);
        $testUser->syncRoles([$userRole]);

        setPermissionsTeamId($devTeam->id);
        $devRole = Role::query()->where('name', 'developer')->where('team_id', $devTeam->id)->firstOrFail();

        $devUser = User::firstOrCreate(
            ['email' => 'dev@example.com'],
            ['name' => 'Developer User', 'password' => 'password', 'is_active' => true]
        );
        $devUser->teams()->syncWithoutDetaching([$devTeam->id]);
        $devUser->syncRoles([$devRole]);
    }
}
