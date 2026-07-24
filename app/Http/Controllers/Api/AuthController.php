<?php

namespace App\Http\Controllers\Api;

use App\Exceptions\InvalidCredentialsException;
use App\Exceptions\UserNotActiveException;
use App\Http\Controllers\Controller;
use App\Http\Requests\LoginRequest;
use App\Services\AuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthController extends Controller
{
    public function __construct(
        private readonly AuthService $authService
    ) {}

    /**
     * Handle user login.
     */
    public function login(LoginRequest $request): JsonResponse
    {
        try {
            $result = $this->authService->login(
                credentials: $request->only(['email', 'password']),
                ipAddress: $request->ip(),
                userAgent: $request->userAgent(),
                teamId: $request->input('team_id')
            );

            return response()->json([
                'message' => 'Login successful',
                'data' => [
                    'user' => [
                        'id' => $result['user']->id,
                        'name' => $result['user']->name,
                        'email' => $result['user']->email,
                        'is_active' => (bool) $result['user']->is_active,
                    ],
                    'access_token' => $result['token'],
                    'token_type' => $result['token_type'],
                    'expires_at' => $result['expires_at'],
                ],
            ], 200);
        } catch (InvalidCredentialsException $e) {
            return response()->json([
                'message' => 'Invalid credentials',
                'error' => $e->getMessage(),
            ], 401);
        } catch (UserNotActiveException $e) {
            return response()->json([
                'message' => 'Account not active',
                'error' => $e->getMessage(),
            ], 403);
        }
    }

    /**
     * Handle user logout.
     */
    public function logout(Request $request): JsonResponse
    {
        $this->authService->logout($request->user());

        return response()->json([
            'message' => 'Logout successful',
        ], 200);
    }
}
