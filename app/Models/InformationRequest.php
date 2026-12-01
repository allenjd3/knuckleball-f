<?php

namespace App\Models;

use App\Enums\InformationRequestStatus;
use App\Enums\InformationRequestType;
use Database\Factories\InformationRequestFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Str;

/**
 * Something members want added to the database: a player's address, or a
 * player who isn't listed yet. Members who want the same thing share one.
 */
class InformationRequest extends Model
{
    /** @use HasFactory<InformationRequestFactory> */
    use HasFactory;

    protected $guarded = [];

    public static function addressKey(int $playerId): string
    {
        return "address:{$playerId}";
    }

    public static function playerKey(string $name, int $categoryId): string
    {
        return 'player:' . $categoryId . ':' . sha1(Str::of($name)->ascii()->lower()->replaceMatches('/[^a-z0-9]+/', ' ')->trim());
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function resolvedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'resolved_by_id');
    }

    public function supporters(): BelongsToMany
    {
        return $this->belongsToMany(User::class)->withPivot('note')->withTimestamps();
    }

    public function scopeOpen(Builder $query): Builder
    {
        return $query->where('status', InformationRequestStatus::Open);
    }

    public function isOpen(): bool
    {
        return $this->status === InformationRequestStatus::Open;
    }

    public function displayName(): string
    {
        return $this->player?->name ?? $this->player_name ?? 'Unknown player';
    }

    protected function casts(): array
    {
        return [
            'type' => InformationRequestType::class,
            'status' => InformationRequestStatus::class,
            'resolved_at' => 'datetime',
        ];
    }
}
