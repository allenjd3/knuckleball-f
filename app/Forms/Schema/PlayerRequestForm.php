<?php

namespace App\Forms\Schema;

use App\Models\Category;
use App\Models\InformationRequest;
use App\Models\User;
use App\Services\InformationRequestService;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

class PlayerRequestForm
{
    /**
     * @return array<int, mixed>
     */
    public static function schema(): array
    {
        return [
            TextInput::make('player_name')->label('Player name')->required()->maxLength(120),
            Select::make('category_id')
                ->label('Category')
                ->options(fn () => Category::query()->orderBy('name')->pluck('name', 'id'))
                ->required(),
            TextInput::make('team_name')->label('Team')->maxLength(120),
            Textarea::make('note')
                ->label('Anything that helps us find them')
                ->helperText('Only editors see this. Please don\'t include home addresses.')
                ->maxLength(280),
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    public static function submit(User $user, array $data): InformationRequest
    {
        return app(InformationRequestService::class)->requestPlayer(
            $user,
            $data['player_name'],
            Category::findOrFail($data['category_id']),
            $data['team_name'] ?? null,
            $data['note'] ?? null,
        );
    }
}
