<?php

namespace App\Models;

use App\Enums\MessageViolation;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message that was refused before it was sent.
 */
class MessageStrike extends Model
{
    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    protected function casts(): array
    {
        return [
            'violation' => MessageViolation::class,
        ];
    }
}
