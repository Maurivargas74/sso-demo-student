<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeamAccessDeniedException extends Exception
{
    protected $message = 'Team access denied.';

    protected $code = 403;

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->message,
            'error' => 'team_access_denied',
        ], $this->code);
    }
}
