<?php

namespace App\Forms\Schema;

use App\Enums\AddressType;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Schemas\Components\Utilities\Get;

class AddressForm
{
    /**
     * Contact fields shared by the player page and the admin panel: a type
     * picker plus the mailing fields or the email field, depending on the type.
     *
     * @return array<int, Radio|TextInput>
     */
    public static function schema(): array
    {
        return [
            Radio::make('type')
                ->label('How do they take requests?')
                ->options(AddressType::class)
                ->default(AddressType::Mail)
                ->inline()
                ->required()
                ->live(),
            TextInput::make('address_1')
                ->visible(fn (Get $get): bool => self::isMailing($get))
                ->required(fn (Get $get): bool => self::isMailing($get))
                ->string()
                ->maxLength(255),
            TextInput::make('address_2')
                ->visible(fn (Get $get): bool => self::isMailing($get))
                ->nullable()
                ->string()
                ->maxLength(255),
            TextInput::make('city')
                ->visible(fn (Get $get): bool => self::isMailing($get))
                ->required(fn (Get $get): bool => self::isMailing($get))
                ->string()
                ->maxLength(255),
            TextInput::make('state')
                ->visible(fn (Get $get): bool => self::isMailing($get))
                ->required(fn (Get $get): bool => self::isMailing($get))
                ->string()
                ->maxLength(255),
            TextInput::make('postal_code')
                ->visible(fn (Get $get): bool => self::isMailing($get))
                ->required(fn (Get $get): bool => self::isMailing($get))
                ->string()
                ->maxLength(255),
            TextInput::make('email')
                ->label('Email for autograph requests')
                ->visible(fn (Get $get): bool => ! self::isMailing($get))
                ->required(fn (Get $get): bool => ! self::isMailing($get))
                ->email()
                ->maxLength(255),
        ];
    }

    private static function isMailing(Get $get): bool
    {
        $type = $get('type');

        return ($type instanceof AddressType ? $type : AddressType::tryFrom((string) $type)) !== AddressType::Email;
    }
}
