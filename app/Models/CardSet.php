<?php

namespace App\Models;

use App\Enums\SetEntryStatus;
use App\Observers\CardSetObserver;
use App\Traits\KeepsTextFamilyFriendly;
use Illuminate\Database\Eloquent\Attributes\ObservedBy;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Support\Facades\Storage;
use Spatie\Sluggable\HasSlug;
use Spatie\Sluggable\SlugOptions;

#[ObservedBy([CardSetObserver::class])]
class CardSet extends Model
{
    use HasFactory;
    use HasSlug;
    use KeepsTextFamilyFriendly;

    public const array SPORTS = [
        'baseball', 'basketball', 'football', 'hockey', 'soccer', 'wrestling', 'golf', 'tennis', 'racing', 'boxing', 'mma',
    ];

    protected $table = 'sets';

    protected $guarded = [];

    public static function normalizedExternalId(?int $year, ?string $brand, string $name, ?string $sport = null): string
    {
        $slug = str(implode(' ', array_filter([$year, $brand, $name])))->slug();

        return 'kb:' . $slug . ($sport ? ':' . str($sport)->slug() : '');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function entries(): HasMany
    {
        return $this->hasMany(SetEntry::class, 'set_id');
    }

    public function checklistItems(): HasMany
    {
        return $this->hasMany(SetChecklistItem::class);
    }

    public function trackers(): HasMany
    {
        return $this->hasMany(UserTrackedSet::class);
    }

    public function userCards(): HasMany
    {
        return $this->hasMany(UserCard::class);
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'set_followers', 'set_id', 'user_id')->withTimestamps();
    }

    public function feeds(): MorphMany
    {
        return $this->morphMany(Feed::class, 'feedable');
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

    /**
     * Hand-built member set trackers, excluding catalog sets.
     */
    public function scopePersonal(Builder $query): Builder
    {
        return $query->whereNull('external_set_id');
    }

    /**
     * Sets any member can browse and track: catalog sets plus public sets.
     */
    public function scopeTrackable(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q->whereNotNull('external_set_id')->orWhere('is_public', true));
    }

    /**
     * Catalog sets come from card recognition / pricing APIs rather than
     * being hand-built by a member, so they don't announce themselves in the feed.
     */
    public function isCatalogSet(): bool
    {
        return $this->external_set_id !== null;
    }

    public function acceptsContributionsFrom(User $user): bool
    {
        return $this->allow_public_contributions
            || $this->user_id === $user->id
            || $user->isSuperAdmin()
            || $user->isEditor();
    }

    /**
     * e.g. "1995 Fleer Basketball" (the brand and sport aren't repeated when
     * the set name already has them).
     */
    public function displayName(): string
    {
        $brand = $this->manufacturer;

        if ($brand && $this->name && str_starts_with(mb_strtolower($this->name), mb_strtolower($brand))) {
            $brand = null;
        }

        $sport = $this->isCatalogSet() ? $this->sportLabel() : null;

        if ($sport && str_contains(mb_strtolower((string) $this->name), mb_strtolower($sport))) {
            $sport = null;
        }

        return trim(implode(' ', array_filter([$this->year, $brand, $this->name, $sport])));
    }

    public function sportLabel(): ?string
    {
        return match ($this->sport) {
            null, '' => null,
            'mma' => 'MMA',
            default => mb_convert_case($this->sport, MB_CASE_TITLE),
        };
    }

    /**
     * Matches every word against the name, manufacturer or year, so
     * "1989 Donruss" finds a 1989 set made by Donruss.
     */
    public function scopeSearch(Builder $query, string $search): Builder
    {
        foreach (preg_split('/\s+/', trim($search), -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $query->where(fn (Builder $query) => $query
                ->where('name', 'like', "%{$word}%")
                ->orWhere('manufacturer', 'like', "%{$word}%")
                ->when(preg_match('/^\d{4}$/', $word), fn (Builder $query) => $query->orWhere('year', (int) $word)));
        }

        return $query;
    }

    public function path(): string
    {
        return route('sets.show', $this->slug);
    }

    public function completionPercentage(): int
    {
        $total = $this->entries()->count();
        if ($total === 0) {
            return 0;
        }
        $signed = $this->entries()->where('status', SetEntryStatus::HaveItSigned->value)->count();

        return (int) round(($signed / $total) * 100);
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
            'allow_public_contributions' => 'boolean',
            'year' => 'integer',
            'total_card_count' => 'integer',
        ];
    }

    /**
     * @return array<int, string>
     */
    protected function familyFriendlyAttributes(): array
    {
        return $this->isCatalogSet() ? [] : ['name', 'description'];
    }
}
