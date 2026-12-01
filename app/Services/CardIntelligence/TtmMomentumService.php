<?php

namespace App\Services\CardIntelligence;

use App\Enums\TtmStatus;
use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use App\Models\UserCard;
use App\Services\CardIntelligence\Data\TtmConfidence;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * The Knuckleball Pro TTM Confidence Score (0–100), built from members'
 * logged postal mails:
 *
 *  - Recent velocity (up to 50 pts): the 90-day success rate, scaled down
 *    until the player has at least three returns in that window.
 *  - All-time return percentage (up to 30 pts): returns over resolved mail
 *    plus anything still pending after 180 days.
 *  - Turnaround bonus (20 pts): median days to return is 21 or fewer.
 *  - RTS penalty (−25 pts each) for return-to-sender logs in the last 60 days.
 */
class TtmMomentumService
{
    public const int VELOCITY_WEIGHT = 50;

    public const int RETURN_RATE_WEIGHT = 30;

    public const int SPEED_BONUS = 20;

    public const int RTS_PENALTY = 25;

    public const int FAST_TURNAROUND_DAYS = 21;

    public const int VELOCITY_FULL_CREDIT_RETURNS = 3;

    public const int STALE_PENDING_DAYS = 180;

    private const int MEDIAN_SAMPLE_SIZE = 25;

    public function scoreForPlayer(Player|int $player): TtmConfidence
    {
        $playerId = $player instanceof Player ? $player->id : $player;

        return $this->scoresForPlayers([$playerId])->get($playerId) ?? TtmConfidence::empty($playerId);
    }

    /**
     * @param  array<int, int>|Collection<int, int>  $playerIds
     * @return Collection<int, TtmConfidence> keyed by player id
     */
    public function scoresForPlayers(array|Collection $playerIds): Collection
    {
        $playerIds = collect($playerIds)->filter()->unique()->values();

        if ($playerIds->isEmpty()) {
            return collect();
        }

        $aggregates = $this->aggregateQuery($playerIds->all())->get()->keyBy('player_id');
        $medians = $this->medianTurnarounds($playerIds->all());

        return $playerIds->mapWithKeys(function (int $playerId) use ($aggregates, $medians) {
            $row = $aggregates->get($playerId);

            if (! $row) {
                return [$playerId => TtmConfidence::empty($playerId)];
            }

            return [$playerId => $this->buildConfidence($playerId, $row, $medians->get($playerId))];
        });
    }

    /**
     * Pro-exclusive queue of active hot signers, ranked by confidence.
     *
     * @return Collection<int, array{player: Player, confidence: TtmConfidence, unsigned_cards_count: int}>
     */
    public function getMostLikelyReturns(User $user, bool $matchMyCollectionOnly = false, int $limit = 50): Collection
    {
        $candidateIds = $this->activeSignerIds();

        $unsignedCounts = UserCard::query()
            ->where('user_id', $user->id)
            ->where('ttm_status', TtmStatus::Unsigned->value)
            ->whereNotNull('player_id')
            ->selectRaw('player_id, count(*) as aggregate')
            ->groupBy('player_id')
            ->pluck('aggregate', 'player_id');

        if ($matchMyCollectionOnly) {
            $candidateIds = $candidateIds->intersect($unsignedCounts->keys()->map(fn ($id) => (int) $id))->values();
        }

        $ranked = $this->scoresForPlayers($candidateIds)
            ->filter(fn (TtmConfidence $confidence) => $confidence->score > 0)
            ->sortByDesc(fn (TtmConfidence $confidence) => [$confidence->score, $confidence->returnsLast90Days])
            ->take($limit);

        $players = Player::query()
            ->with(['media', 'team'])
            ->whereIn('id', $ranked->keys())
            ->get()
            ->keyBy('id');

        return $ranked
            ->filter(fn (TtmConfidence $confidence, int $playerId) => $players->has($playerId))
            ->map(fn (TtmConfidence $confidence, int $playerId) => [
                'player' => $players->get($playerId),
                'confidence' => $confidence,
                'unsigned_cards_count' => (int) ($unsignedCounts[$playerId] ?? 0),
            ])
            ->values();
    }

    /**
     * Live ticker of the latest returns and RTS logs across the community.
     *
     * @return Collection<int, array{mail: PostalMail, player: ?Player, status: string, turnaround_days: ?int, confidence: TtmConfidence}>
     */
    public function getRecentReturnsFeed(int $limit = 30): Collection
    {
        $mails = PostalMail::query()
            ->with(['user', 'signer.signable'])
            ->where(fn (Builder $query) => $query->whereNotNull('returned_date')->orWhere('is_failed', true))
            ->whereHas('signer', fn (Builder $query) => $query->where('signable_type', 'player'))
            ->orderByRaw('COALESCE(returned_date, updated_at) DESC')
            ->limit($limit)
            ->get();

        $confidences = $this->scoresForPlayers($mails->map(fn (PostalMail $mail) => $mail->playerId()));

        return $mails->map(function (PostalMail $mail) use ($confidences) {
            $playerId = $mail->playerId();

            return [
                'mail' => $mail,
                'player' => $mail->signer?->signable instanceof Player ? $mail->signer->signable : null,
                'status' => $mail->is_failed ? 'rts' : 'returned',
                'turnaround_days' => $mail->returned_date && $mail->date_sent
                    ? (int) $mail->date_sent->diffInDays($mail->returned_date)
                    : null,
                'confidence' => $confidences->get($playerId) ?? TtmConfidence::empty((int) $playerId),
            ];
        });
    }

    /**
     * Players with at least one successful return in the last 90 days.
     *
     * @return Collection<int, int>
     */
    private function activeSignerIds(): Collection
    {
        return PostalMail::query()
            ->join('signers', 'signers.id', '=', 'postal_mails.signer_id')
            ->where('signers.signable_type', 'player')
            ->where('postal_mails.is_failed', false)
            ->where('postal_mails.returned_date', '>=', now()->subDays(90))
            ->distinct()
            ->pluck('signers.signable_id')
            ->map(fn ($id) => (int) $id)
            ->values();
    }

    /**
     * @param  array<int, int>  $playerIds
     */
    private function aggregateQuery(array $playerIds): Builder
    {
        $success = 'postal_mails.is_failed = 0 AND postal_mails.returned_date IS NOT NULL';
        $failure = 'postal_mails.is_failed = 1';
        $resolvedAt = 'COALESCE(postal_mails.returned_date, postal_mails.updated_at)';

        return PostalMail::query()
            ->join('signers', 'signers.id', '=', 'postal_mails.signer_id')
            ->where('signers.signable_type', 'player')
            ->whereIn('signers.signable_id', $playerIds)
            ->groupBy('signers.signable_id')
            ->selectRaw('signers.signable_id as player_id')
            ->selectRaw("SUM(CASE WHEN {$success} THEN 1 ELSE 0 END) as successes")
            ->selectRaw("SUM(CASE WHEN {$failure} THEN 1 ELSE 0 END) as failures")
            ->selectRaw(
                'SUM(CASE WHEN postal_mails.is_failed = 0 AND postal_mails.returned_date IS NULL AND postal_mails.date_sent < ? THEN 1 ELSE 0 END) as stale_pending',
                [now()->subDays(self::STALE_PENDING_DAYS)]
            )
            ->selectRaw("SUM(CASE WHEN {$success} AND postal_mails.returned_date >= ? THEN 1 ELSE 0 END) as successes_30", [now()->subDays(30)])
            ->selectRaw("SUM(CASE WHEN {$success} AND postal_mails.returned_date >= ? THEN 1 ELSE 0 END) as successes_90", [now()->subDays(90)])
            ->selectRaw("SUM(CASE WHEN {$failure} AND {$resolvedAt} >= ? THEN 1 ELSE 0 END) as failures_90", [now()->subDays(90)])
            ->selectRaw("SUM(CASE WHEN {$failure} AND {$resolvedAt} >= ? THEN 1 ELSE 0 END) as failures_60", [now()->subDays(60)]);
    }

    /**
     * Median turnaround (days) over each player's most recent successful returns.
     *
     * @param  array<int, int>  $playerIds
     * @return Collection<int, float>
     */
    private function medianTurnarounds(array $playerIds): Collection
    {
        return PostalMail::query()
            ->join('signers', 'signers.id', '=', 'postal_mails.signer_id')
            ->where('signers.signable_type', 'player')
            ->whereIn('signers.signable_id', $playerIds)
            ->where('postal_mails.is_failed', false)
            ->whereNotNull('postal_mails.returned_date')
            ->whereNotNull('postal_mails.date_sent')
            ->orderByDesc('postal_mails.returned_date')
            ->get(['signers.signable_id as player_id', 'postal_mails.date_sent', 'postal_mails.returned_date'])
            ->groupBy('player_id')
            ->map(fn (Collection $mails) => (float) $mails
                ->take(self::MEDIAN_SAMPLE_SIZE)
                ->map(fn (PostalMail $mail) => max(0, $mail->date_sent->diffInDays($mail->returned_date)))
                ->median());
    }

    private function buildConfidence(int $playerId, object $row, ?float $medianDays): TtmConfidence
    {
        $successes = (int) $row->successes;
        $failures = (int) $row->failures;
        $successes90 = (int) $row->successes_90;
        $failures90 = (int) $row->failures_90;
        $failures60 = (int) $row->failures_60;

        $velocity = 0.0;
        if ($successes90 + $failures90 > 0) {
            $recentSuccessRate = $successes90 / ($successes90 + $failures90);
            $volumeFactor = min(1, $successes90 / self::VELOCITY_FULL_CREDIT_RETURNS);
            $velocity = self::VELOCITY_WEIGHT * $recentSuccessRate * $volumeFactor;
        }

        $allTimeDenominator = $successes + $failures + (int) $row->stale_pending;
        $allTimeRate = $allTimeDenominator > 0 ? $successes / $allTimeDenominator : null;
        $returnRatePoints = self::RETURN_RATE_WEIGHT * ($allTimeRate ?? 0);

        $speedBonus = $medianDays !== null && $medianDays <= self::FAST_TURNAROUND_DAYS ? self::SPEED_BONUS : 0;

        $score = $velocity + $returnRatePoints + $speedBonus - (self::RTS_PENALTY * $failures60);

        return new TtmConfidence(
            playerId: $playerId,
            score: (int) round(max(0, min(100, $score))),
            returnsLast30Days: (int) $row->successes_30,
            returnsLast90Days: $successes90,
            rtsLast90Days: $failures90,
            rtsLast60Days: $failures60,
            allTimeReturns: $successes,
            allTimeRts: $failures,
            allTimeReturnRate: $allTimeRate !== null ? round($allTimeRate * 100, 1) : null,
            medianTurnaroundDays: $medianDays,
        );
    }
}
