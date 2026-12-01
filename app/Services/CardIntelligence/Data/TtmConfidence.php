<?php

namespace App\Services\CardIntelligence\Data;

final readonly class TtmConfidence
{
    public const string HOT_STREAK = 'Hot Streak';

    public const string RTS_WARNING = 'RTS Warning';

    public function __construct(
        public int $playerId,
        public int $score,
        public int $returnsLast30Days,
        public int $returnsLast90Days,
        public int $rtsLast90Days,
        public int $rtsLast60Days,
        public int $allTimeReturns,
        public int $allTimeRts,
        public ?float $allTimeReturnRate,
        public ?float $medianTurnaroundDays,
    ) {}

    public static function empty(int $playerId): self
    {
        return new self($playerId, 0, 0, 0, 0, 0, 0, 0, null, null);
    }

    /**
     * @return array<int, string>
     */
    public function badges(): array
    {
        return array_values(array_filter([
            $this->returnsLast30Days >= 3 && $this->rtsLast60Days === 0 ? self::HOT_STREAK : null,
            $this->rtsLast60Days > 0 ? self::RTS_WARNING : null,
        ]));
    }

    public function tier(): string
    {
        return match (true) {
            $this->score >= 80 => 'hot',
            $this->score >= 50 => 'warm',
            $this->score > 0 => 'cool',
            default => 'cold',
        };
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'player_id' => $this->playerId,
            'score' => $this->score,
            'tier' => $this->tier(),
            'badges' => $this->badges(),
            'returns_last_30_days' => $this->returnsLast30Days,
            'returns_last_90_days' => $this->returnsLast90Days,
            'rts_last_60_days' => $this->rtsLast60Days,
            'all_time_returns' => $this->allTimeReturns,
            'all_time_rts' => $this->allTimeRts,
            'all_time_return_rate' => $this->allTimeReturnRate,
            'median_turnaround_days' => $this->medianTurnaroundDays,
        ];
    }
}
