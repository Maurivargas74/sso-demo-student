<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class InvalidCredentialsException extends Exception
{
    protected $message = 'Invalid credentials provided.';

    protected $code = 401;

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->message,
            'error' => 'invalid_credentials',
        ], $this->code);
    }
}
