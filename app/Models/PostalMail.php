<?php

namespace App\Models;

use App\Actions\UpdateFeedItem;
use App\Enums\FailureReason;
use App\Enums\SendMethod;
use App\Events\PostalMailDeleted;
use App\Jobs\GenerateReturnCard;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

class PostalMail extends Model
{
    use HasFactory;

    protected $guarded = [];

    /**
     * Mirrors the column default so a newly created send knows its method before being refreshed.
     *
     * @var array<string, mixed>
     */
    protected $attributes = [
        'method' => SendMethod::Mail->value,
    ];

    protected static function booted()
    {
        static::updated(function (PostalMail $postalMail) {
            UpdateFeedItem::execute($postalMail, $postalMail->comment);

            if ($postalMail->returned_date && $postalMail->wasChanged(['is_failed', 'returned_date', 'date_sent'])) {
                GenerateReturnCard::dispatch($postalMail->id);
            }
        });

        static::deleting(function (PostalMail $postalMail) {
            PostalMailDeleted::dispatch($postalMail->id);
        });
    }

    public function feeMaterials(): BelongsToMany
    {
        return $this->belongsToMany(FeeMaterial::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function signer(): BelongsTo
    {
        return $this->belongsTo(Signer::class);
    }

    public function player(): BelongsTo
    {
        return $this->signer->signable();
    }

    public function card(): HasOne
    {
        return $this->hasOne(Card::class)->latestOfMany()->withDefault(fn () => new NoCard);
    }

    public function cards(): HasMany
    {
        return $this->hasMany(Card::class);
    }

    public function feeds(): MorphMany
    {
        return $this->morphMany(Feed::class, 'feedable');
    }

    /**
     * Failed sends logged before failure reasons existed, or saved without one.
     *
     * @param  Builder<PostalMail>  $query
     */
    public function scopeUnlabeledFailures(Builder $query): void
    {
        $query->where('is_failed', true)->whereNull('failure_reason');
    }

    /**
     * Sends that got an answer the player is responsible for: returned or failed, except
     * return-to-sender, which means the address was bad rather than the player not signing.
     *
     * @param  Builder<PostalMail>  $query
     */
    public function scopeCountsTowardResponseRate(Builder $query): void
    {
        $query
            ->where(fn (Builder $query): Builder => $query
                ->whereNotNull('postal_mails.returned_date')
                ->orWhere('postal_mails.is_failed', true))
            ->where(fn (Builder $query): Builder => $query
                ->whereNull('postal_mails.failure_reason')
                ->orWhere('postal_mails.failure_reason', '!=', FailureReason::ReturnToSender));
    }

    public function getFollowableId(): int
    {
        return $this->user_id;
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    public function generateMeta(array $overrides = []): array
    {
        $user = $this->user;
        $player = $this->player;
        $cards = $this->cards()->with('media')->get();

        $cardPhotos = $cards->flatMap(fn ($card) => $card->media)->pluck('url')->toArray();

        $playerPhoto = null;
        $category = null;
        if ($player instanceof Player) {
            $player->loadMissing('media', 'team.category');
            $playerPhoto = $player->media?->url;
            $category = $player->team?->category?->name;
        }

        return [
            'photo' => $user->profile_photo_url,
            'user' => $user->name,
            'user_path' => $user->path(),
            'player' => $player->name,
            'player_path' => $player->path(),
            'player_photo' => $playerPhoto,
            'category' => $category,
            'date_sent' => $this->date_sent,
            'date_returned' => $this->returned_date,
            'turnaround_days' => $this->returned_date && $this->date_sent
                ? (int) $this->date_sent->diffInDays($this->returned_date)
                : null,
            'is_failed' => (bool) $this->is_failed,
            'failure_reason' => $this->failure_reason?->value,
            'send_method' => ($this->method ?? SendMethod::Mail)->value,
            'card_photos' => $cardPhotos,
            'cards_count' => $cards->count(),
            ...$overrides,
        ];
    }

    public function fail(?FailureReason $reason = null): bool
    {
        $this->is_failed = true;
        $this->failure_reason = $reason ?? $this->failure_reason;

        return $this->save();
    }

    protected function casts(): array
    {
        return [
            'date_sent' => 'datetime',
            'returned_date' => 'datetime',
            'is_failed' => 'boolean',
            'failure_reason' => FailureReason::class,
            'method' => SendMethod::class,
        ];
    }
}
