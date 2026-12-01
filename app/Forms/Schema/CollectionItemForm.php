<?php

namespace App\Forms\Schema;

use App\Enums\CollectionItemType;
use App\Enums\TtmStatus;
use Filament\Forms\Components\Checkbox;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;

class CollectionItemForm
{
    /**
     * @return array<int, mixed>
     */
    public static function schema(): array
    {
        $isCard = fn (Get $get): bool => self::isTradingCard($get('item_type'));

        return [
            Select::make('item_type')
                ->label('Item Type')
                ->options(CollectionItemType::options())
                ->default(CollectionItemType::Card->value)
                ->selectablePlaceholder(false)
                ->required()
                ->live()
                ->afterStateUpdated(fn (Set $set, mixed $state) => $set('is_custom_private', ! self::isTradingCard($state))),
            TextInput::make('player_name')
                ->label(fn (Get $get): string => $isCard($get) ? 'Player' : 'Title')
                ->placeholder(fn (Get $get): string => $isCard($get) ? 'e.g. Mark Grace' : 'e.g. Coach business card, Springfield PD patch')
                ->required()
                ->maxLength(255),
            TextInput::make('year')->integer()->minValue(1860)->maxValue(2100)->visible($isCard),
            TextInput::make('brand')->placeholder('e.g. Donruss')->maxLength(120)->visible($isCard),
            TextInput::make('set_name')->label('Set')->maxLength(255)->visible($isCard),
            TextInput::make('card_number')->maxLength(40)->visible($isCard),
            Select::make('ttm_status')
                ->label('Status')
                ->options(collect(TtmStatus::cases())->mapWithKeys(fn (TtmStatus $status) => [$status->value => $status->label()])->all())
                ->default(TtmStatus::Unsigned->value)
                ->selectablePlaceholder(false)
                ->required(),
            TextInput::make('storage_location')->label('Storage Location')->placeholder('e.g. Binder 2')->maxLength(120),
            self::storyNote(),
            FileUpload::make('front_image_path')
                ->label('Photo')
                ->nullable()
                ->image()
                ->maxSize(10240)
                ->disk(config('knuckleball.card_images.disk'))
                ->directory(fn (): string => config('knuckleball.card_images.directory') . '/' . auth()->id()),
            Checkbox::make('dmca_certification')
                ->label('I certify that I own this image or have a legitimate license/permission to share it. I understand that Knuckleball follows a strict DMCA policy and will remove infringing content and terminate repeat infringer accounts.')
                ->rules(fn (Get $get): array => filled($get('front_image_path')) ? ['accepted'] : [])
                ->dehydrated(false),
            Toggle::make('is_custom_private')
                ->label('Only show this to me')
                ->default(false)
                ->hidden($isCard),
        ];
    }

    public static function storyNote(): Textarea
    {
        return Textarea::make('story_note')
            ->label('Story in the Ink')
            ->placeholder('e.g. Pulled from a wax pack in 1990, signed TTM in 12 days')
            ->helperText('Optional. Anyone who can see this item or return can read it.')
            ->nullable()
            ->rows(3)
            ->maxLength(1000);
    }

    private static function isTradingCard(mixed $itemType): bool
    {
        $itemType = $itemType instanceof CollectionItemType ? $itemType->value : $itemType;

        return ($itemType ?? CollectionItemType::Card->value) === CollectionItemType::Card->value;
    }
}
