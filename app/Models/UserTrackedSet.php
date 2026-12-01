<?php

namespace App\Models;

use App\Enums\SetGoalType;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class UserTrackedSet extends Model
{
    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function cardSet(): BelongsTo
    {
        return $this->belongsTo(CardSet::class);
    }

    protected function casts(): array
    {
        return [
            'goal_type' => SetGoalType::class,
            'is_public' => 'boolean',
        ];
    }
}
