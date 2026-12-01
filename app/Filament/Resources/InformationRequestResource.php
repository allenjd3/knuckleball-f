<?php

namespace App\Filament\Resources;

use App\Enums\InformationRequestStatus;
use App\Enums\InformationRequestType;
use App\Filament\Resources\InformationRequestResource\Pages\ListInformationRequests;
use App\Models\InformationRequest;
use App\Models\Player;
use App\Services\InformationRequestService;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class InformationRequestResource extends Resource
{
    protected static ?string $model = InformationRequest::class;

    protected static ?string $navigationLabel = 'Member Requests';

    protected static ?string $modelLabel = 'member request';

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-hand-raised';

    public static function getNavigationBadge(): ?string
    {
        $open = InformationRequest::query()->open()->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->query(fn () => InformationRequest::query()->with(['player', 'category'])->withCount('supporters'))
            ->defaultSort('supporters_count', 'desc')
            ->columns([
                TextColumn::make('supporters_count')->label('Members')->sortable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn (InformationRequestType $state) => $state->label()),
                TextColumn::make('name')
                    ->state(fn (InformationRequest $record) => $record->displayName())
                    ->url(fn (InformationRequest $record) => $record->player?->path()),
                TextColumn::make('category.name')->label('Category')->placeholder('—'),
                TextColumn::make('team_name')->label('Team')->placeholder('—'),
                TextColumn::make('status')
                    ->badge()
                    ->formatStateUsing(fn (InformationRequestStatus $state) => $state->label())
                    ->color(fn (InformationRequestStatus $state) => $state->color()),
                TextColumn::make('created_at')->label('First asked')->since()->sortable(),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->options(collect(InformationRequestStatus::cases())->mapWithKeys(fn ($status) => [$status->value => $status->label()]))
                    ->default(InformationRequestStatus::Open->value),
                SelectFilter::make('type')
                    ->options(collect(InformationRequestType::cases())->mapWithKeys(fn ($type) => [$type->value => $type->label()])),
            ])
            ->recordActions([
                Action::make('members')
                    ->label('Members')
                    ->icon('heroicon-o-users')
                    ->color('gray')
                    ->modalSubmitAction(false)
                    ->modalContent(fn (InformationRequest $record) => view('information-request-members', [
                        'members' => $record->supporters()->latest('information_request_user.created_at')->limit(100)->get(),
                    ])),
                Action::make('addAddress')
                    ->label('Add address')
                    ->icon('heroicon-o-map-pin')
                    ->visible(fn (InformationRequest $record) => $record->isOpen() && $record->type === InformationRequestType::Address)
                    ->url(AddressResource::getUrl('create')),
                Action::make('addPlayer')
                    ->label('Add player')
                    ->icon('heroicon-o-user-plus')
                    ->visible(fn (InformationRequest $record) => $record->isOpen() && $record->type === InformationRequestType::Player)
                    ->url(PlayerResource::getUrl('create')),
                Action::make('fulfill')
                    ->label('Mark added')
                    ->icon('heroicon-o-check-circle')
                    ->color('success')
                    ->visible(fn (InformationRequest $record) => $record->isOpen())
                    ->authorize(fn (InformationRequest $record) => auth()->user()->can('update', $record))
                    ->modalDescription('Everyone who asked will be notified.')
                    ->requiresConfirmation()
                    ->schema(fn (InformationRequest $record) => $record->type === InformationRequestType::Player ? [
                        Select::make('player_id')
                            ->label('Player profile')
                            ->searchable()
                            ->getSearchResultsUsing(fn (string $search) => Player::query()
                                ->where('published_at', '<=', now())
                                ->where('rejected', false)
                                ->where('name', 'like', "%{$search}%")
                                ->with('team')
                                ->limit(20)
                                ->get()
                                ->mapWithKeys(fn (Player $player) => [$player->id => $player->name . ($player->team ? " ({$player->team->name})" : '')]))
                            ->getOptionLabelUsing(fn ($value) => Player::find($value)?->name)
                            ->exists('players', 'id')
                            ->required(),
                    ] : [])
                    ->action(fn (InformationRequest $record, array $data) => app(InformationRequestService::class)->fulfill(
                        $record,
                        auth()->user(),
                        isset($data['player_id']) ? Player::findOrFail($data['player_id']) : null,
                    )),
                Action::make('decline')
                    ->icon('heroicon-o-x-circle')
                    ->color('danger')
                    ->visible(fn (InformationRequest $record) => $record->isOpen())
                    ->authorize(fn (InformationRequest $record) => auth()->user()->can('update', $record))
                    ->schema([
                        TextInput::make('reason')->helperText('Sent to everyone who asked.')->required()->maxLength(200),
                    ])
                    ->action(fn (InformationRequest $record, array $data) => app(InformationRequestService::class)->decline($record, auth()->user(), $data['reason'])),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListInformationRequests::route('/'),
        ];
    }
}
