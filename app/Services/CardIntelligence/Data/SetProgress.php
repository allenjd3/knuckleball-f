<?php

namespace App\Services\CardIntelligence\Data;

use App\Enums\SetGoalType;

final readonly class SetProgress
{
    public const string SIGNED = 'signed';

    public const string IN_TRANSIT = 'in_transit';

    public const string OWNED = 'owned';

    public const string MISSING = 'missing';

    /**
     * @param  array<int, array{checklist_item_id: ?int, card_number: string, parallel: string, player_id: ?int, player_name: string, status: string}>  $slots
     */
    public function __construct(
        public int $cardSetId,
        public int $total,
        public int $signed,
        public int $inTransit,
        public int $owned,
        public SetGoalType $goalType = SetGoalType::SignedTtm,
        public array $slots = [],
    ) {}

    public function missing(): int
    {
        return max(0, $this->total - $this->signed - $this->inTransit - $this->owned);
    }

    public function completionPercentage(): int
    {
        if ($this->total === 0) {
            return 0;
        }

        $complete = $this->goalType === SetGoalType::BaseCollection
            ? $this->signed + $this->inTransit + $this->owned
            : $this->signed;

        return (int) min(100, round(($complete / $this->total) * 100));
    }

    /**
     * Width percentages for the segmented progress bar.
     *
     * @return array{signed: float, in_transit: float, owned: float}
     */
    public function segments(): array
    {
        if ($this->total === 0) {
            return ['signed' => 0, 'in_transit' => 0, 'owned' => 0];
        }

        return [
            'signed' => round($this->signed / $this->total * 100, 2),
            'in_transit' => round($this->inTransit / $this->total * 100, 2),
            'owned' => round($this->owned / $this->total * 100, 2),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(bool $withSlots = false): array
    {
        return array_filter([
            'card_set_id' => $this->cardSetId,
            'goal_type' => $this->goalType->value,
            'total' => $this->total,
            'signed' => $this->signed,
            'in_transit' => $this->inTransit,
            'owned' => $this->owned,
            'missing' => $this->missing(),
            'completion_percentage' => $this->completionPercentage(),
            'segments' => $this->segments(),
            'slots' => $withSlots ? $this->slots : null,
        ], fn ($value) => $value !== null);
    }
}
