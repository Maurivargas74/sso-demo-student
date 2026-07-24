<?php

namespace App\Services;

use App\Exceptions\InvalidCredentialsException;
use App\Exceptions\UserNotActiveException;
use App\Models\LoginLog;
use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class AuthService
{
    /**
     * Authenticate user and generate access token.
     *
     * @param  array{email: string, password: string}  $credentials
     * @return array{user: User, token: string, token_type: string, expires_at: string}
     *
     * @throws InvalidCredentialsException
     * @throws UserNotActiveException
     */
    public function login(array $credentials, ?string $ipAddress = null, ?string $userAgent = null, ?int $teamId = null): array
    {
        $user = User::where('email', $credentials['email'])->first();

        if (! $user || ! Hash::check($credentials['password'], $user->password)) {
            throw new InvalidCredentialsException('Invalid credentials provided.');
        }

        if (! $user->is_active) {
            throw new UserNotActiveException('User account is not active.');
        }

        $tokenResult = $user->createToken('Personal Access Token');

        $this->logLogin($user, $ipAddress, $userAgent, $teamId);

        return [
            'user' => $user,
            'token' => $tokenResult->accessToken,
            'token_type' => 'Bearer',
            'expires_at' => $tokenResult->token->expires_at->toIso8601String(),
        ];
    }

    /**
     * Revoke all user tokens (logout).
     */
    public function logout(User $user): void
    {
        $user->tokens()->delete();
    }

    /**
     * Get currently authenticated user.
     */
    public function getAuthenticatedUser(): ?User
    {
        return Auth::user();
    }

    /**
     * Generate new access token for user.
     *
     * @return array{token: string, token_type: string, expires_at: string}
     */
    public function generateToken(User $user, string $tokenName = 'API Token'): array
    {
        if (! $user->is_active) {
            throw new UserNotActiveException('User account is not active.');
        }

        $tokenResult = $user->createToken($tokenName);

        return [
            'token' => $tokenResult->accessToken,
            'token_type' => 'Bearer',
            'expires_at' => $tokenResult->token->expires_at->toIso8601String(),
        ];
    }

    /**
     * Validate if user is active.
     *
     * @throws UserNotActiveException
     */
    public function validateActiveUser(User $user): void
    {
        if (! $user->is_active) {
            throw new UserNotActiveException('User account is not active.');
        }
    }

    /**
     * Log user login attempt.
     */
    protected function logLogin(User $user, ?string $ipAddress, ?string $userAgent, ?int $teamId): void
    {
        LoginLog::create([
            'user_id' => $user->id,
            'team_id' => $teamId,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
            'logged_at' => now(),
        ]);
    }
}
