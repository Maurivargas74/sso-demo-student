<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Laravel\Passport\Client;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateClientCredentials
{
    public function handle(Request $request, Closure $next): Response
    {
        $clientId = $request->header('X-Client-Id');
        $clientSecret = $request->header('X-Client-Secret');

        if (! $clientId || ! $clientSecret) {
            return response()->json(['error' => 'Missing client credentials.'], 401);
        }

        $client = Client::query()
            ->where('id', $clientId)
            ->where('revoked', false)
            ->first();

        if (! $client || ! Hash::check($clientSecret, $client->secret)) {
            return response()->json(['error' => 'Invalid client credentials.'], 401);
        }

        $request->attributes->set('oauth_client', $client);

        return $next($request);
    }
}
