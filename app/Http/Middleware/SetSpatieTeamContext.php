<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetSpatieTeamContext
{
    /**
     * Set the Spatie permission team context from the session so that
     *
     * @can Blade directives work correctly with team-scoped permissions.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User) {
            $teamId = session('current_team_id');

            if (! $teamId) {
                $teamId = $user->teams()->first()?->id;
            }

            if ($teamId) {
                setPermissionsTeamId($teamId);
            }
        }

        return $next($request);
    }
}
