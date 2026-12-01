<?php

namespace App\Models;

use App\Enums\MessageReportReason;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A member's report of a conversation, with the recent messages saved so the
 * evidence survives if an account is later deleted.
 */
class MessageReport extends Model
{
    protected $guarded = [];

    public function conversation(): BelongsTo
    {
        return $this->belongsTo(Conversation::class);
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reporter_id');
    }

    public function reportedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_user_id');
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_id');
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereNull('resolved_at');
    }

    public function resolve(User $admin): void
    {
        $this->update(['resolved_at' => now(), 'resolved_by_id' => $admin->id]);
    }

    protected function casts(): array
    {
        return [
            'reason' => MessageReportReason::class,
            'transcript' => 'array',
            'resolved_at' => 'datetime',
        ];
    }
}
