<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class CardNotRecognizedException extends RuntimeException
{
    public function __construct()
    {
        parent::__construct("We couldn't identify that card. Try a sharper photo or add it manually.");
    }

    public function render(): JsonResponse
    {
        return response()->json(['message' => $this->getMessage()], 422);
    }
}
