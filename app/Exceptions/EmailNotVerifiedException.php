<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class EmailNotVerifiedException extends RuntimeException
{
    public function render(): JsonResponse
    {
        return response()->json(['message' => 'Confirm your email to scan cards. Check your inbox for the link.', 'email_unverified' => true], 403);
    }
}
