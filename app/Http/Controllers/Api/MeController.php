<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SwitchTeamRequest;
use App\Models\Team;
use App\Services\PermissionService;
use App\Services\SsoPermissionFilter;
use App\Services\TeamService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MeController extends Controller
{
    public function __construct(
        private readonly TeamService $teamService,
        private readonly PermissionService $permissionService,
        private readonly SsoPermissionFilter $filter
    ) {}

    /**
     * Get authenticated user information.
     */
    public function show(Request $request): JsonResponse
    {
        return response()->json([
            'data' => $this->serializeUser($request->user()),
        ], 200);
    }

    /**
     * Get authenticated user's roles in current team context.
     */
    public function roles(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentTeam = $this->teamService->getCurrentTeam($user);

        if (! $currentTeam) {
            return response()->json([
                'message' => 'No team context available',
                'data' => [],
            ], 200);
        }

        $roles = $this->permissionService->getUserRolesWithPermissions($user, $currentTeam);

        $client = $this->filter->resolveClientFromToken($request->user()->token());
        $prefix = $this->filter->getPrefix($client);

        return response()->json([
            'data' => [
                'team' => $currentTeam->slug,
                'team_name' => $currentTeam->name,
                'roles' => $this->filter->filterRoles($roles->toArray(), $prefix),
            ],
        ], 200);
    }

    /**
     * Get authenticated user's permissions in current team context.
     */
    public function permissions(Request $request): JsonResponse
    {
        $user = $request->user();
        $currentTeam = $this->teamService->getCurrentTeam($user);

        if (! $currentTeam) {
            return response()->json([
                'message' => 'No team context available',
                'data' => [],
            ], 200);
        }

        $permissions = $this->permissionService->getUserPermissions($user, $currentTeam);

        $client = $this->filter->resolveClientFromToken($request->user()->token());
        $prefix = $this->filter->getPrefix($client);

        return response()->json([
            'data' => [
                'team' => $currentTeam->slug,
                'team_name' => $currentTeam->name,
                'permissions' => $this->filter->filterPermissions($permissions, $prefix),
            ],
        ], 200);
    }

    /**
     * Get authenticated user's teams.
     */
    public function teams(Request $request): JsonResponse
    {
        $user = $request->user();
        $teams = $this->teamService->getUserTeams($user);

        return response()->json([
            'data' => $teams->map(fn ($team) => [
                'name' => $team->name,
                'slug' => $team->slug,
            ])->values(),
        ], 200);
    }

    /**
     * Switch the authenticated user's current team context.
     */
    public function switchTeam(SwitchTeamRequest $request): JsonResponse
    {
        $user = $request->user();
        $team = Team::query()->where('slug', $request->validated('team_slug'))->firstOrFail();

        $this->teamService->switchTeam($user, $team);

        return response()->json([
            'message' => 'Team switched successfully.',
            'data' => [
                'team' => $team->slug,
                'team_name' => $team->name,
            ],
        ], 200);
    }

    /**
     * Serialize a user model to an API representation.
     *
     * @return array<string, mixed>
     */
    private function serializeUser(mixed $user): array
    {
        if (! $user) {
            return [];
        }

        return [
            'id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'is_active' => (bool) $user->is_active,
            'created_at' => $user->created_at?->toIso8601String(),
            'updated_at' => $user->updated_at?->toIso8601String(),
        ];
    }
}
