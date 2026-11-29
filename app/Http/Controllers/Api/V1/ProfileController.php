<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TtmStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\PostalMailResource;
use App\Http\Resources\V1\UserCardResource;
use App\Services\SetProgressService;
use App\Services\UserStatsService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\Rule;

/**
 * Data behind the mobile profile's Sent Mail / Returns / Stats tabs.
 */
class ProfileController extends Controller
{
    public function mail(Request $request): AnonymousResourceCollection
    {
        $request->validate(['status' => ['nullable', Rule::in(['sent', 'returned'])]]);

        $mail = $request->user()->postalMails()
            ->with('signer.signable.media')
            ->when($request->input('status', 'sent') === 'sent',
                fn ($query) => $query->whereNull('returned_date')->where('is_failed', false)->orderByDesc('date_sent'),
                fn ($query) => $query->where(fn ($q) => $q->whereNotNull('returned_date')->orWhere('is_failed', true))
                    ->orderByRaw('COALESCE(returned_date, updated_at) DESC'))
            ->paginate(30);

        return PostalMailResource::collection($mail);
    }

    public function stats(Request $request, UserStatsService $stats, SetProgressService $setProgress): JsonResponse
    {
        $user = $request->user();
        $trackedSets = $setProgress->trackedSetsFor($user);
        $cards = $user->userCards();

        return response()->json([
            'data' => [
                'ttm' => $stats->compute($user),
                'collection' => [
                    'signed_cards' => (clone $cards)->where('ttm_status', TtmStatus::Signed->value)->count(),
                    'ready_to_mail' => (clone $cards)->where('ttm_status', TtmStatus::Unsigned->value)->count(),
                    'in_the_mail' => (clone $cards)->where('ttm_status', TtmStatus::Sent->value)->count(),
                    'total_cards' => (clone $cards)->count(),
                    'sets_in_progress' => $trackedSets->filter(fn ($row) => $row['progress']->completionPercentage() < 100)->count(),
                    'completion_percentage' => $trackedSets->isEmpty() ? 0 : (int) round($trackedSets->avg(fn ($row) => $row['progress']->completionPercentage())),
                ],
                'featured' => UserCardResource::collection(
                    (clone $cards)->with(['player.media', 'cardSet'])->where('is_featured', true)->latest('returned_at')->limit(12)->get()
                )->resolve($request),
            ],
        ]);
    }
}
