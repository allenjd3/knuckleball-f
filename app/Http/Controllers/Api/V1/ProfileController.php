<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\TtmStatus;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\PostalMailResource;
use App\Models\Player;
use App\Models\PostalMail;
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
        $request->validate([
            'status' => ['nullable', Rule::in(['sent', 'returned', 'pinned'])],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $status = $request->input('status', 'sent');
        $search = trim((string) $request->input('q'));

        if ($status === 'pinned') {
            return PostalMailResource::collection(
                $request->user()->postalMails()->with(['signer.signable.media', 'cards.media'])->whereNotNull('pinned_at')->orderBy('pinned_at')->get()
            );
        }

        $mail = $request->user()->postalMails()
            ->with(['signer.signable.media', 'cards.media'])
            ->when($search !== '', fn ($query) => $query->whereHas('signer', fn ($signer) => $signer
                ->whereHasMorph('signable', [Player::class], fn ($player) => $player->where('name', 'like', "%{$search}%"))))
            ->when($status === 'sent',
                fn ($query) => $query->whereNull('returned_date')->where('is_failed', false)->orderByDesc('date_sent'),
                fn ($query) => $query->where(fn ($q) => $q->whereNotNull('returned_date')->orWhere('is_failed', true))
                    ->orderByRaw('COALESCE(returned_date, updated_at) DESC'))
            ->paginate(30);

        return PostalMailResource::collection($mail);
    }

    public function togglePin(Request $request, PostalMail $mail): JsonResponse
    {
        abort_unless($mail->user_id === $request->user()->id, 403);

        if ($mail->pinned_at) {
            $mail->setPinned(false);
        } elseif (! $mail->isSuccessfulReturn()) {
            return response()->json(['message' => 'Only successful returns can be pinned.'], 422);
        } elseif ($request->user()->postalMails()->whereNotNull('pinned_at')->count() >= PostalMail::MAX_PINNED) {
            return response()->json(['message' => 'You can pin up to ' . PostalMail::MAX_PINNED . ' returns. Unpin one first.'], 422);
        } else {
            $mail->setPinned(true);
        }

        return response()->json(['data' => ['id' => $mail->id, 'is_pinned' => $mail->pinned_at !== null]]);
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
                'pinned_returns' => PostalMailResource::collection(
                    $user->postalMails()->with(['signer.signable.media', 'cards.media'])->whereNotNull('pinned_at')->orderBy('pinned_at')->get()
                )->resolve($request),
            ],
        ]);
    }
}
