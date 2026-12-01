<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A record of every messaging suspension, for accountability.
 */
class ModerationAction extends Model
{
    public const SUSPENDED = 'suspended';

    public const LIFTED = 'lifted';

    protected $guarded = [];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(User::class, 'admin_id');
    }

    protected function casts(): array
    {
        return [
            'until' => 'datetime',
        ];
    }
}
