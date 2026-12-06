<?php

namespace App\Forms\Schema;

use App\Enums\AddressType;
use App\Models\Address;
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
                ->live()
                ->disabledOn('edit')
                ->helperText(fn (string $operation): ?string => $operation === 'edit' ? 'To switch between mail and email, add a new contact instead.' : null),
            TextInput::make('address_1')
                ->visible(fn (Get $get, ?Address $record): bool => self::isMailing($get, $record))
                ->required(fn (Get $get, ?Address $record): bool => self::isMailing($get, $record))
                ->string()
                ->maxLength(255),
            TextInput::make('address_2')
                ->visible(fn (Get $get, ?Address $record): bool => self::isMailing($get, $record))
                ->nullable()
                ->string()
                ->maxLength(255),
            TextInput::make('city')
                ->visible(fn (Get $get, ?Address $record): bool => self::isMailing($get, $record))
                ->required(fn (Get $get, ?Address $record): bool => self::isMailing($get, $record))
                ->string()
                ->maxLength(255),
            TextInput::make('state')
                ->visible(fn (Get $get, ?Address $record): bool => self::isMailing($get, $record))
                ->required(fn (Get $get, ?Address $record): bool => self::isMailing($get, $record))
                ->string()
                ->maxLength(255),
            TextInput::make('postal_code')
                ->visible(fn (Get $get, ?Address $record): bool => self::isMailing($get, $record))
                ->required(fn (Get $get, ?Address $record): bool => self::isMailing($get, $record))
                ->string()
                ->maxLength(255),
            TextInput::make('email')
                ->label('Email for autograph requests')
                ->visible(fn (Get $get, ?Address $record): bool => ! self::isMailing($get, $record))
                ->required(fn (Get $get, ?Address $record): bool => ! self::isMailing($get, $record))
                ->email()
                ->maxLength(255),
        ];
    }

    /**
     * An existing contact keeps its saved type, since the type can't change on edit.
     */
    private static function isMailing(Get $get, ?Address $record): bool
    {
        $type = $record?->type ?? $get('type');

        return ($type instanceof AddressType ? $type : AddressType::tryFrom((string) $type)) !== AddressType::Email;
    }
}
