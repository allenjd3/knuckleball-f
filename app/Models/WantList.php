<?php

namespace App\Models;

use App\Notifications\WantListPlayerAdded;
use App\Traits\KeepsTextFamilyFriendly;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

class WantList extends Model
{
    use HasFactory;
    use HasSlug;
    use KeepsTextFamilyFriendly;

    protected $guarded = [];

    protected $casts = [
        'is_public' => 'boolean',
    ];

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
        // Eloquent's default pivot table name (player_want_list) doesn't
        // match the migrated table (want_list_player) — must be named
        // explicitly.
        return $this->belongsToMany(Player::class, 'want_list_player')
            ->withPivot('note')
            ->withTimestamps();
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'want_list_followers')->withTimestamps();
    }

    public function addPlayer(Player $player, ?string $note = null): void
    {
        $this->players()->syncWithoutDetaching([$player->id => ['note' => $note]]);

        if ($this->is_public) {
            $this->followers->each(fn ($follower) => $follower->notify(new WantListPlayerAdded($this, $player)));
        }
    }

    public function isFollowedBy(User $user): bool
    {
        return $this->followers()->where('user_id', $user->id)->exists();
    }

    public function scopePublic(Builder $query): Builder
    {
        return $query->where('is_public', true);
    }

    public function path(): string
    {
        return route('wantLists.show', $this->slug);
    }

    public function getSlugOptions(): SlugOptions
    {
        return SlugOptions::create()
            ->generateSlugsFrom('name')
            ->saveSlugsTo('slug');
    }

    /**
     * @return array<int, string>
     */
    protected function familyFriendlyAttributes(): array
    {
        return ['name', 'description'];
    }
}
