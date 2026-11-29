<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\V1\PlayerSummaryResource;
use App\Models\Player;
use App\Services\CardIntelligence\Data\TtmConfidence;
use App\Services\CardIntelligence\TtmMomentumService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TrendsController extends Controller
{
    public function mostLikelyReturns(Request $request, TtmMomentumService $momentum): JsonResponse
    {
        $request->validate([
            'match_my_collection' => ['nullable', 'boolean'],
            'limit' => ['nullable', 'integer', 'between:1,100'],
        ]);

        $rows = $momentum->getMostLikelyReturns(
            $request->user(),
            $request->boolean('match_my_collection'),
            $request->integer('limit', 50),
        );

        return response()->json([
            'data' => $rows->map(fn (array $row) => [
                'player' => PlayerSummaryResource::make($row['player'])->resolve($request),
                'confidence' => $row['confidence']->toArray(),
                'unsigned_cards_count' => $row['unsigned_cards_count'],
            ]),
        ]);
    }

    public function recentReturns(Request $request, TtmMomentumService $momentum): JsonResponse
    {
        $request->validate(['limit' => ['nullable', 'integer', 'between:1,100']]);

        $rows = $momentum->getRecentReturnsFeed($request->integer('limit', 30));

        return response()->json([
            'data' => $rows->map(fn (array $row) => [
                'id' => $row['mail']->id,
                'status' => $row['status'],
                'player' => $row['player'] instanceof Player ? PlayerSummaryResource::make($row['player'])->resolve($request) : null,
                'collector' => [
                    'name' => $row['mail']->user?->name,
                    'handle' => $row['mail']->user?->handle,
                ],
                'date_sent' => $row['mail']->date_sent?->toDateString(),
                'returned_date' => $row['mail']->returned_date?->toDateString(),
                'turnaround_days' => $row['turnaround_days'],
                'score' => $row['confidence']->score,
                'badges' => $row['confidence']->badges(),
            ]),
            'badge_legend' => [TtmConfidence::HOT_STREAK, TtmConfidence::RTS_WARNING],
        ]);
    }
}
