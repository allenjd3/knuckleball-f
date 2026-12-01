<?php

namespace App\Models;

use App\Actions\UpdateFeedItem;
use App\Events\PostalMailDeleted;
use App\Jobs\GenerateReturnCard;
use App\Observers\PostalMailObserver;
use App\Traits\KeepsTextFamilyFriendly;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\Relations\MorphMany;

#[ObservedBy([PostalMailObserver::class])]
class PostalMail extends Model
{
    use HasFactory;
    use KeepsTextFamilyFriendly;

    public const int MAX_PINNED = 6;

    protected $guarded = [];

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

    public function isSuccessfulReturn(): bool
    {
        return $this->returned_date !== null && ! $this->is_failed;
    }

    /**
     * Pin or unpin this return on the owner's profile showcase. Writes the
     * column directly so feed and return-card hooks don't fire.
     */
    public function setPinned(bool $pinned): void
    {
        $this->pinned_at = $pinned ? now() : null;
        static::query()->whereKey($this->id)->update(['pinned_at' => $this->pinned_at]);
    }

    /**
     * The best photo for showing off this return: a photo of a returned
     * card if the member added one, otherwise the player's photo.
     */
    public function showcasePhotoPath(): ?string
    {
        $cardPhoto = $this->cards->flatMap(fn (Card $card) => $card->media)->first()?->url;

        if ($cardPhoto) {
            return $cardPhoto;
        }

        $player = $this->signer?->signable;

        return $player instanceof Player ? $player->media?->url : null;
    }

    public function playerId(): ?int
    {
        $signer = $this->signer;

        return $signer && $signer->signable_type === 'player' ? (int) $signer->signable_id : null;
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
            'card_photos' => $cardPhotos,
            'cards_count' => $cards->count(),
            ...$overrides,
        ];
    }

    public function fail(): bool
    {
        $this->is_failed = true;

        return $this->save();
    }

    protected function casts(): array
    {
        return [
            'date_sent' => 'datetime',
            'returned_date' => 'datetime',
            'is_failed' => 'boolean',
            'pinned_at' => 'datetime',
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function familyFriendlyAttributes(): array
    {
        return ['comment', 'story_note'];
    }
}
