<?php

namespace App\Services;

use App\Exceptions\TeamAccessDeniedException;
use App\Models\Team;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;

class TeamService
{
    /**
     * @param  array<string, mixed>  $filters
     */
    public function paginate(array $filters = [], string $search = ''): LengthAwarePaginator
    {
        return Team::query()
            ->when($search, fn ($q) => $q->where('name', 'like', "%{$search}%"))
            ->when(isset($filters['is_active']), fn ($q) => $q->where('is_active', $filters['is_active']))
            ->latest()
            ->paginate(15);
    }

    public function findOrFail(int|string $id): Team
    {
        return Team::findOrFail($id);
    }

    /** @return array<string, mixed> */
    public function formState(): array
    {
        return [];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function store(array $data): Team
    {
        $team = Team::create($data);

        RbacChangeTracker::record(
            scope: 'team_user',
            operation: 'create',
            entityType: Team::class,
            entityId: $team->id,
            newValues: ['name' => $team->name, 'slug' => $team->slug],
        );

        return $team;
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public function update(Team $team, array $data): void
    {
        $oldValues = $team->only(['name', 'slug', 'is_active']);

        $team->update($data);

        $newValues = $team->fresh()->only(['name', 'slug', 'is_active']);

        RbacChangeTracker::record(
            scope: 'team_user',
            operation: 'update',
            entityType: Team::class,
            entityId: $team->id,
            oldValues: $oldValues,
            newValues: $newValues,
        );
    }

    public function delete(Team $team): void
    {
        $teamId = $team->id;
        $team->delete();

        RbacChangeTracker::record(
            scope: 'team_user',
            operation: 'delete',
            entityType: Team::class,
            entityId: $teamId,
        );
    }

    /**
     * Switch user's current team context.
     *
     * @throws TeamAccessDeniedException
     */
    public function switchTeam(User $user, Team $team): void
    {
        if (! $this->userBelongsToTeam($user, $team)) {
            throw new TeamAccessDeniedException('User does not belong to the specified team.');
        }

        if (! $team->is_active) {
            throw new TeamAccessDeniedException('Team is not active.');
        }

        session(['current_team_id' => $team->id]);
    }

    public function userBelongsToTeam(User $user, Team $team): bool
    {
        return $user->teams()->where('teams.id', $team->id)->exists();
    }

    public function getCurrentTeam(User $user): ?Team
    {
        $teamId = session('current_team_id');

        if (! $teamId) {
            return $user->teams()->first();
        }

        return $user->teams()->find($teamId);
    }

    /**
     * @return Collection<int, Team>
     */
    public function getUserTeams(User $user): Collection
    {
        return $user->teams()->where('teams.is_active', true)->get();
    }

    /**
     * @throws TeamAccessDeniedException
     */
    public function validateTeamAccess(User $user, Team $team): void
    {
        if (! $this->userBelongsToTeam($user, $team)) {
            throw new TeamAccessDeniedException('User does not have access to this team.');
        }

        if (! $team->is_active) {
            throw new TeamAccessDeniedException('Team is not active.');
        }
    }
}
