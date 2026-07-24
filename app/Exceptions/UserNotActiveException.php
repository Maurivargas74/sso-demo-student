<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class UserNotActiveException extends Exception
{
    protected $message = 'User account is not active.';

    protected $code = 403;

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->message,
            'error' => 'user_not_active',
        ], $this->code);
    }
}
