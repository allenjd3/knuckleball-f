<?php

namespace App\Enums;

enum CollectionItemType: string
{
    case Card = 'card';
    case BusinessCard = 'business_card';
    case IndexCard = 'index_card';
    case Patch = 'patch';
    case Other = 'other';

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $type) => [$type->value => $type->label()])
            ->all();
    }

    /**
     * Filter pills on My Collection. Patches and other items share one pill.
     *
     * @return array<string, array{label: string, types: array<int, self>}>
     */
    public static function filters(): array
    {
        return [
            'all' => ['label' => 'All', 'types' => self::cases()],
            'card' => ['label' => 'Trading Cards', 'types' => [self::Card]],
            'business_card' => ['label' => 'Business Cards', 'types' => [self::BusinessCard]],
            'index_card' => ['label' => 'Index Cards', 'types' => [self::IndexCard]],
            'patch_other' => ['label' => 'Patches & Other', 'types' => [self::Patch, self::Other]],
        ];
    }

    public function label(): string
    {
        return match ($this) {
            self::Card => 'Trading Card',
            self::BusinessCard => 'Signed Business Card',
            self::IndexCard => 'Index Card / Flat',
            self::Patch => 'Patch / Challenge Coin',
            self::Other => 'Photo / Ball / Other',
        };
    }

    public function shortLabel(): string
    {
        return match ($this) {
            self::Card => 'Card',
            self::BusinessCard => 'Business Card',
            self::IndexCard => 'Index Card',
            self::Patch => 'Patch',
            self::Other => 'Other',
        };
    }
}
