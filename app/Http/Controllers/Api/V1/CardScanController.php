<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\ScanCardRequest;
use App\Http\Resources\V1\UserCardResource;
use App\Services\CardIntelligence\TtmMomentumService;
use App\Services\CardScanService;
use App\Services\DuplicateCardService;
use App\Services\SetProgressService;
use Illuminate\Http\JsonResponse;

class CardScanController extends Controller
{
    public function __invoke(
        ScanCardRequest $request,
        CardScanService $scanner,
        TtmMomentumService $momentum,
        SetProgressService $setProgress,
    ): JsonResponse {
        $user = $request->user();

        $result = $scanner->scan(
            $user,
            $request->file('image'),
            $request->input('storage_location'),
            $request->boolean('auto_add_to_set', true),
            $request->boolean('is_signed'),
            array_values(array_filter((array) $request->input('read_text', []), 'is_string')),
        );

        $card = $result['card']->load(['player.media', 'player.team', 'cardSet']);
        $confidence = $card->player_id ? $momentum->scoreForPlayer($card->player_id) : null;
        $progress = $card->cardSet ? $setProgress->progressFor($user, $card->cardSet) : null;

        return response()->json([
            'card' => UserCardResource::make($card)->resolve($request),
            'recognition' => $result['recognized']->toArray(),
            'pricing' => $result['price']?->toArray(),
            'ttm_confidence' => $confidence?->toArray(),
            'set_progress' => $progress?->toArray(),
            'other_copies' => app(DuplicateCardService::class)->otherCopiesCount($card),
            'remaining_free_scans' => $user->fresh()->remainingFreeScans(),
        ], 201);
    }
}
