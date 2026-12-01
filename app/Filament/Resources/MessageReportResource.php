<?php

namespace App\Filament\Resources;

use App\Enums\MessageReportReason;
use App\Filament\Resources\MessageReportResource\Pages\ListMessageReports;
use App\Filament\Support\MessagingSuspension;
use App\Models\MessageReport;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Resources\Resource;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;

class MessageReportResource extends Resource
{
    protected static ?string $model = MessageReport::class;

    protected static string|BackedEnum|null $navigationIcon = 'heroicon-o-flag';

    public static function getNavigationBadge(): ?string
    {
        $open = MessageReport::query()->open()->count();

        return $open > 0 ? (string) $open : null;
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn ($query) => $query->with(['reporter', 'reportedUser', 'resolvedBy']))
            ->columns([
                TextColumn::make('created_at')->label('Reported')->since()->sortable(),
                TextColumn::make('reason')->formatStateUsing(fn (MessageReportReason $state) => $state->label())->badge(),
                TextColumn::make('reportedUser.name')->label('Member reported')->placeholder('Deleted account'),
                TextColumn::make('reporter.name')->label('Reported by')->placeholder('Automatic or deleted'),
                TextColumn::make('details')->limit(60)->placeholder('None'),
                TextColumn::make('resolved_at')->label('Status')->badge()
                    ->state(fn (MessageReport $record) => $record->resolved_at ? 'Resolved' : 'Open')
                    ->color(fn (string $state) => $state === 'Open' ? 'danger' : 'success'),
            ])
            ->filters([
                TernaryFilter::make('resolved_at')
                    ->label('Status')
                    ->nullable()
                    ->trueLabel('Resolved')
                    ->falseLabel('Open')
                    ->default(false),
                SelectFilter::make('reason')->options(collect(MessageReportReason::cases())->mapWithKeys(fn (MessageReportReason $reason) => [$reason->value => $reason->label()])->all()),
            ])
            ->recordActions([
                Action::make('review')
                    ->icon('heroicon-o-eye')
                    ->authorize('view')
                    ->modalHeading('Reported conversation')
                    ->modalContent(fn (MessageReport $record) => view('filament.message-report', ['report' => $record]))
                    ->modalSubmitAction(false)
                    ->modalCancelActionLabel('Close'),
                MessagingSuspension::suspendAction(
                    fn (MessageReport $record): ?User => $record->reportedUser,
                    fn (MessageReport $record): MessageReport => $record,
                ),
                MessagingSuspension::liftAction(fn (MessageReport $record): ?User => $record->reportedUser),
                Action::make('resolve')
                    ->icon('heroicon-o-check')
                    ->color('success')
                    ->authorize('update')
                    ->visible(fn (MessageReport $record) => ! $record->resolved_at)
                    ->requiresConfirmation()
                    ->action(fn (MessageReport $record) => $record->resolve(auth()->user())),
            ])
            ->defaultSort('created_at', 'desc');
    }

    public static function getPages(): array
    {
        return [
            'index' => ListMessageReports::route('/'),
        ];
    }
}
