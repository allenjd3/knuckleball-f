<?php

namespace App\Services;

use App\Models\Feed;
use App\Models\Player;
use App\Models\PostalMail;
use Illuminate\Support\Facades\Cache;

class HomepageService
{
    private const CACHE_SECONDS = 600;

    private const MINIMUM_PROFILES = 15785;

    /**
     * @return array{profiles: string}
     */
    public function stats(): array
    {
        return Cache::remember('homepage.stats', self::CACHE_SECONDS, function (): array {
            $profiles = Player::query()->where('published_at', '<', now()->endOfDay())->where('rejected', false)->count();

            return [
                'profiles' => number_format(max($profiles, self::MINIMUM_PROFILES)) . '+',
            ];
        });
    }

    /**
     * @return array<int, array{slug: string, player: string, days: int|null, isReturn: bool}>
     */
    public function tickerItems(): array
    {
        return Cache::remember('homepage.ticker', self::CACHE_SECONDS, fn (): array => Feed::query()
            ->where('feedable_type', PostalMail::class)
            ->where('created_at', '>=', now()->subDays(60))
            ->latest()
            ->limit(20)
            ->get()
            ->reject(fn (Feed $feed): bool => (bool) data_get($feed->meta, 'is_failed'))
            ->map(fn (Feed $feed): array => [
                'slug' => basename(data_get($feed->meta, 'user_path', '')),
                'player' => data_get($feed->meta, 'player', ''),
                'days' => data_get($feed->meta, 'turnaround_days'),
                'isReturn' => ! empty(data_get($feed->meta, 'date_returned')),
            ])
            ->filter(fn (array $item): bool => $item['slug'] && $item['player'])
            ->values()
            ->all());
    }
}
