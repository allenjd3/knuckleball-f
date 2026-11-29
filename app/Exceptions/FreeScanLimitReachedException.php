<?php

namespace App\Exceptions;

use Illuminate\Http\JsonResponse;
use RuntimeException;

class FreeScanLimitReachedException extends RuntimeException
{
    public function __construct(public readonly int $limit)
    {
        parent::__construct("You've used all {$limit} free scans this month. Upgrade to Knuckleball Pro for unlimited scanning.");
    }

    public function render(): JsonResponse
    {
        return response()->json([
            'message' => $this->getMessage(),
            'upgrade_required' => true,
            'free_scan_limit' => $this->limit,
        ], 402);
    }
}
