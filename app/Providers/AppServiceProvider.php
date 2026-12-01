<?php

namespace App\Providers;

use App\Services\CardIntelligence\CardMarketPricingService;
use App\Services\CardIntelligence\CardRecognitionService;
use App\Services\CardIntelligence\Drivers\CardSightPricingDriver;
use App\Services\CardIntelligence\Drivers\CardSightRecognitionDriver;
use App\Services\CardIntelligence\Drivers\SportsCardsProPricingDriver;
use App\Services\CardIntelligence\Drivers\XimilarRecognitionDriver;
use Filament\Forms\Components\FileUpload;
use Filament\Infolists\Components\ImageEntry;
use Filament\Support\Colors\Color;
use Filament\Support\Facades\FilamentColor;
use Filament\Tables\Columns\ImageColumn;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use SocialiteProviders\Apple\Provider as AppleProvider;
use SocialiteProviders\Manager\SocialiteWasCalled;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->bind(CardRecognitionService::class, fn ($app) => new CardRecognitionService(
            collect(config('knuckleball.card_intelligence.recognition_drivers'))
                ->map(fn (string $driver) => match (trim($driver)) {
                    'cardsight' => $app->make(CardSightRecognitionDriver::class),
                    'ximilar' => $app->make(XimilarRecognitionDriver::class),
                    default => null,
                })
                ->filter()
                ->values()
                ->all()
        ));

        $this->app->bind(CardMarketPricingService::class, fn ($app) => new CardMarketPricingService(
            match (config('knuckleball.card_intelligence.pricing_driver')) {
                'cardsight' => $app->make(CardSightPricingDriver::class),
                'sportscardspro' => $app->make(SportsCardsProPricingDriver::class),
                default => null,
            }
        ));
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        Event::listen(SocialiteWasCalled::class, fn (SocialiteWasCalled $event) => $event->extendSocialite('apple', AppleProvider::class));

        Paginator::defaultSimpleView('vendor.pagination.simple-tailwind');
        Relation::morphMap([
            'player' => 'App\Models\Player',
        ]);

        FilamentColor::register([
            'danger' => Color::Red,
            'gray' => Color::Zinc,
            'info' => Color::Blue,
            'primary' => Color::generateV3Palette('#d83c40'),
            'success' => Color::Green,
            'warning' => Color::Amber,
        ]);

        FileUpload::configureUsing(fn (FileUpload $fileUpload) => $fileUpload
            ->visibility('public'));

        ImageColumn::configureUsing(fn (ImageColumn $imageColumn) => $imageColumn
            ->visibility('public'));

        ImageEntry::configureUsing(fn (ImageEntry $imageEntry) => $imageEntry
            ->visibility('public'));
    }
}
