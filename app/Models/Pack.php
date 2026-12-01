<?php

namespace App\Models;

use App\Enums\PackVisibility;
use App\Notifications\PackPlayerAdded;
use App\Observers\PackObserver;
use App\Traits\KeepsTextFamilyFriendly;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

#[ObservedBy([PackObserver::class])]
class Pack extends Model
{
    use HasFactory;
    use HasSlug;
    use KeepsTextFamilyFriendly;

    protected $guarded = [];

    protected static function booted(): void
    {
        static::saving(function (Pack $pack) {
            if ($pack->isDirty('visibility') || ! $pack->exists) {
                $pack->visibility ??= ($pack->is_public ?? true) ? PackVisibility::Public : PackVisibility::Private;
                $pack->is_public = $pack->visibility->isVisibleToOthers();

                return;
            }

            if ($pack->isDirty('is_public')) {
                $pack->visibility = match (true) {
                    ! $pack->is_public => PackVisibility::Private,
                    $pack->visibility === PackVisibility::Collaborative => PackVisibility::Collaborative,
                    default => PackVisibility::Public,
                };
            }
        });
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function players(): BelongsToMany
    {
        return $this->belongsToMany(Player::class)
            ->withPivot('note')
            ->withTimestamps();
    }

    public function items(): HasMany
    {
        return $this->hasMany(PackItem::class, 'card_pack_id');
    }

    public function copiedFrom(): BelongsTo
    {
        return $this->belongsTo(Pack::class, 'copied_from_pack_id');
    }

    public function copies(): HasMany
    {
        return $this->hasMany(Pack::class, 'copied_from_pack_id');
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'pack_followers')->withTimestamps();
    }

    public function addPlayer(Player $player, ?string $note = null): void
    {
        $this->players()->syncWithoutDetaching([
            $player->id => ['note' => $note],
        ]);

        if ($this->is_public) {
            $this->followers->each(fn ($follower) => $follower->notify(new PackPlayerAdded($this, $player)));
        }
    }

    public function isViewableBy(?User $user): bool
    {
        return $this->visibility->isVisibleToOthers()
            || $user?->id === $this->user_id
            || (bool) $user?->isSuperAdmin();
    }

    public function acceptsItemsFrom(User $user): bool
    {
        return $user->id === $this->user_id
            || $this->visibility === PackVisibility::Collaborative
            || $user->isSuperAdmin();
    }

    /**
     * Copy this pack (players and curated card targets) onto another member's profile.
     */
    public function copyFor(User $user): Pack
    {
        return DB::transaction(function () use ($user) {
            $copy = Pack::create([
                'user_id' => $user->id,
                'category_id' => $this->category_id,
                'name' => $this->name,
                'description' => $this->description,
                'cover_image' => $this->cover_image,
                'visibility' => PackVisibility::Private,
                'copied_from_pack_id' => $this->id,
            ]);

            $copy->players()->sync(
                $this->players->mapWithKeys(fn (Player $player) => [$player->id => ['note' => $player->pivot->note]])->all()
            );

            $this->items->each(fn (PackItem $item) => $copy->items()->create([
                'player_id' => $item->player_id,
                'card_set_id' => $item->card_set_id,
                'card_number' => $item->card_number,
                'notes' => $item->notes,
                'added_by_user_id' => $user->id,
            ]));

            return $copy;
        });
    }

    public function isFollowedBy(User $user): bool
    {
        return $this->followers()->where('user_id', $user->id)->exists();
    }

    public function coverImageUrl(): ?string
    {
        return $this->cover_image ? Storage::url($this->cover_image) : null;
    }

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    public function path(): string
    {
        return route('packs.show', $this->slug);
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('name')
            ->saveSlugsTo('slug');
    }

    protected function casts(): array
    {
        return [
            'is_public' => 'boolean',
            'visibility' => PackVisibility::class,
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function familyFriendlyAttributes(): array
    {
        return ['name', 'description'];
    }
}
