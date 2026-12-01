<?php

namespace App\Models;

use App\Enums\EntitlementSource;
use App\Enums\OfferStatus;
use App\Enums\Role;
use App\Enums\TtmStatus;
use App\Services\Data\MarketplaceReputation;
use App\Traits\HasProfilePhoto;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Laravel\Cashier\Billable;
use Laravel\Fortify\TwoFactorAuthenticatable;
use Laravel\Sanctum\HasApiTokens;

class User extends Authenticatable implements FilamentUser
{
    use Billable;
    use HasApiTokens;
    use HasFactory;
    use HasProfilePhoto;
    use Notifiable;
    use TwoFactorAuthenticatable;

    protected $guarded = [];

    protected $hidden = [
        'password',
        'remember_token',
        'two_factor_recovery_codes',
        'two_factor_secret',
        'expo_push_token',
        'mailing_name',
        'mailing_address_1',
        'mailing_address_2',
        'mailing_city',
        'mailing_state',
        'mailing_postal_code',
    ];

    protected $appends = [
        'profile_photo_url',
    ];

    public static function generateSlug(string $name): string
    {
        return str()->slug($name . ' ' . substr(str()->random(), 0, 5), '-');
    }

    protected static function booted(): void
    {
        static::creating(function (User $user) {
            $user->slug = User::generateSlug($user->name);
            $user->handle = str($user->slug)->camel();
        });
    }

    public function teams(): HasMany
    {
        return $this->hasMany(Team::class);
    }

    public function wantLists(): HasMany
    {
        return $this->hasMany(WantList::class);
    }

    public function packs(): HasMany
    {
        return $this->hasMany(Pack::class);
    }

    public function cardSets(): HasMany
    {
        return $this->hasMany(CardSet::class);
    }

    public function postalMails(): HasMany
    {
        return $this->hasMany(PostalMail::class);
    }

    public function inPersonAutographs(): HasMany
    {
        return $this->hasMany(InPersonAutograph::class);
    }

    public function userCards(): HasMany
    {
        return $this->hasMany(UserCard::class);
    }

    public function conversations(): BelongsToMany
    {
        return $this->belongsToMany(Conversation::class, 'conversation_participants')
            ->withPivot('last_read_at')
            ->withTimestamps();
    }

    public function unreadConversationsCount(): int
    {
        return $this->conversations()
            ->whereHas('messages', fn (Builder $query) => $query
                ->where('messages.user_id', '!=', $this->id)
                ->where(fn (Builder $q) => $q
                    ->whereNull('conversation_participants.last_read_at')
                    ->orWhereColumn('messages.created_at', '>', 'conversation_participants.last_read_at')))
            ->count();
    }

    public function tradeReviewsReceived(): HasMany
    {
        return $this->hasMany(TradeReview::class, 'reviewee_id');
    }

    public function marketplaceReputation(): MarketplaceReputation
    {
        $completedDeals = Offer::query()
            ->where('status', OfferStatus::Completed->value)
            ->where(fn (Builder $query) => $query->where('from_user_id', $this->id)->orWhere('to_user_id', $this->id))
            ->count();

        $reviews = $this->tradeReviewsReceived()->selectRaw('count(*) as total, avg(rating) as average')->first();

        return new MarketplaceReputation(
            completedDeals: $completedDeals,
            reviewsCount: (int) $reviews->total,
            averageRating: $reviews->average !== null ? round((float) $reviews->average, 1) : null,
        );
    }

    public function hasReturnAddress(): bool
    {
        return filled($this->mailing_address_1) && filled($this->mailing_city) && filled($this->mailing_postal_code);
    }

    /**
     * @return array<int, string> the member's mailing address as printable lines
     */
    public function returnAddressLines(): array
    {
        return array_values(array_filter([
            $this->mailing_name ?: $this->name,
            $this->mailing_address_1,
            $this->mailing_address_2,
            trim(implode(' ', array_filter([
                $this->mailing_city ? $this->mailing_city . ',' : null,
                $this->mailing_state,
                $this->mailing_postal_code,
            ]))),
        ]));
    }

    public function trackedSets(): HasMany
    {
        return $this->hasMany(UserTrackedSet::class);
    }

    public function isPro(): bool
    {
        return $this->pro_expires_at?->isFuture() ?? false;
    }

    public function scopePro(Builder $query): Builder
    {
        return $query->where('pro_expires_at', '>', now());
    }

    /**
     * Extend Pro access from a billing provider. Access never shrinks here, so a
     * user who pays on both web and mobile keeps the later expiry.
     */
    public function grantProUntil(Carbon $expiresAt, EntitlementSource $source): void
    {
        if ($this->pro_expires_at && $this->pro_expires_at->greaterThan($expiresAt)) {
            return;
        }

        $this->forceFill([
            'pro_expires_at' => $expiresAt,
            'pro_entitlement_source' => $source->value,
        ])->save();
    }

    /**
     * End Pro access, but only when the provider revoking it is the one that
     * granted the current entitlement.
     */
    public function revokePro(EntitlementSource $source, ?Carbon $endedAt = null): void
    {
        if ($this->pro_entitlement_source !== null && $this->pro_entitlement_source !== $source->value) {
            return;
        }

        $this->forceFill(['pro_expires_at' => $endedAt ?? now()])->save();
    }

    public function revenueCatAppUserId(): string
    {
        if (! $this->revenuecat_app_user_id) {
            $this->forceFill(['revenuecat_app_user_id' => 'kb_' . Str::uuid()->toString()])->save();
        }

        return $this->revenuecat_app_user_id;
    }

    /**
     * Free members get a monthly scan allowance; the counter rolls over a
     * month after the window opened.
     */
    public function remainingFreeScans(): ?int
    {
        if ($this->isPro()) {
            return null;
        }

        $this->resetScanWindowIfExpired();

        return max(0, (int) config('knuckleball.pro.free_scan_limit') - (int) $this->monthly_scan_count);
    }

    public function hasReachedFreeScanLimit(): bool
    {
        return $this->remainingFreeScans() === 0;
    }

    public function recordScan(): void
    {
        $this->resetScanWindowIfExpired();

        $this->forceFill([
            'monthly_scan_count' => (int) $this->monthly_scan_count + 1,
            'scan_count_reset_at' => $this->scan_count_reset_at ?? now()->addMonth(),
        ])->save();
    }

    public function unsignedPlayerIds(): array
    {
        return $this->userCards()
            ->where('ttm_status', TtmStatus::Unsigned->value)
            ->whereNotNull('player_id')
            ->distinct()
            ->pluck('player_id')
            ->all();
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->role->isAdmin();
    }

    public function isEditor(): bool
    {
        return (bool) $this->role->isEditor();
    }

    public function isPublished(): bool
    {
        return $this->published_at?->isPast() ?? false;
    }

    public function canAccessPanel(Panel $panel): bool
    {
        return $this->isEditor() || $this->isSuperAdmin();
    }

    public function follow(User $user): array
    {
        return $this->following()->syncWithoutDetaching($user->id);
    }

    public function unfollow(User $user)
    {
        return $this->following()->detach($user->id);
    }

    public function followers(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'followables', 'followable_id', 'follower_id');
    }

    public function following(): BelongsToMany
    {
        return $this->belongsToMany(User::class, 'followables', 'follower_id', 'followable_id');
    }

    public function cards(): HasMany
    {
        return $this->hasMany(Card::class);
    }

    public function addresses(): HasMany
    {
        return $this->hasMany(Address::class);
    }

    public function approveTag(SignerTag $signerTag)
    {
        if ($this->cannot('update', $signerTag)) {
            return;
        }

        $signerTag->signer
            ->signable
            ->tags()
            ->updateExistingPivot($signerTag->tag_id, ['approved_at' => now()]);
    }

    public function rejectTag(SignerTag $signerTag)
    {
        if ($this->cannot('update', $signerTag)) {
            return;
        }

        $signerTag->signer
            ->signable
            ->tags()
            ->detach([$signerTag->tag_id]);
    }

    public function path(): string
    {
        return route('users.profile', ['user' => $this]);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    public function events(): HasMany
    {
        return $this->hasMany(Event::class);
    }

    public function featuredListings(): HasMany
    {
        return $this->hasMany(FeaturedListing::class);
    }

    public function informationRequests(): BelongsToMany
    {
        return $this->belongsToMany(InformationRequest::class)->withPivot('note')->withTimestamps();
    }

    public function watchlist(): BelongsToMany
    {
        return $this->belongsToMany(Player::class, 'watchlist_players')->withTimestamps();
    }

    public function isWatching(Player $player): bool
    {
        return $this->watchlist()->where('player_id', $player->id)->exists();
    }

    public function isPromoter(): bool
    {
        return $this->subscribed('promoter');
    }

    public function cardShops(): HasMany
    {
        return $this->hasMany(CardShop::class);
    }

    public function savedShops(): BelongsToMany
    {
        return $this->belongsToMany(CardShop::class, 'saved_shops')->withTimestamps();
    }

    public function isSavedShop(CardShop $shop): bool
    {
        return $this->savedShops()->where('card_shop_id', $shop->id)->exists();
    }

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'published_at' => 'datetime',
            'handle_changed_at' => 'datetime',
            'role' => Role::class,
            'card_show_alerts' => 'boolean',
            'pro_expires_at' => 'datetime',
            'scan_count_reset_at' => 'datetime',
            'monthly_scan_count' => 'integer',
        ];
    }

    private function resetScanWindowIfExpired(): void
    {
        if ($this->scan_count_reset_at && $this->scan_count_reset_at->isPast()) {
            $this->forceFill([
                'monthly_scan_count' => 0,
                'scan_count_reset_at' => now()->addMonth(),
            ])->save();
        }
    }
}
