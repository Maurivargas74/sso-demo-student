<?php

namespace App\Exceptions;

use Exception;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PermissionDeniedException extends Exception
{
    protected $message = 'Permission denied.';

    protected $code = 403;

    public function render(Request $request): JsonResponse
    {
        return response()->json([
            'message' => $this->message,
            'error' => 'permission_denied',
        ], $this->code);
    }
}
