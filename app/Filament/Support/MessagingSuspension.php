<?php

namespace App\Filament\Support;

use App\Models\MessageReport;
use App\Models\User;
use App\Services\MessagingModerator;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Illuminate\Database\Eloquent\Model;

class MessagingSuspension
{
    private const DURATIONS = ['1' => '1 day', '7' => '7 days', '30' => '30 days', 'permanent' => 'Permanently'];

    /**
     * @param  Closure(Model): ?User  $member
     * @param  (Closure(Model): MessageReport)|null  $report
     */
    public static function suspendAction(Closure $member, ?Closure $report = null): Action
    {
        return Action::make('suspendMessaging')
            ->label('Suspend messaging')
            ->icon('heroicon-o-no-symbol')
            ->color('danger')
            ->visible(fn (Model $record): bool => self::canModerate($member($record)) && ! $member($record)->isMessagingSuspended())
            ->modalDescription('The member is emailed. The rest of their account keeps working.')
            ->schema([
                Select::make('duration')->options(self::DURATIONS)->default('7')->required(),
                Textarea::make('note')->label('Note for other admins')->maxLength(500),
            ])
            ->action(function (Model $record, array $data) use ($member, $report): void {
                $user = $member($record);
                abort_unless(self::canModerate($user), 403);

                $until = $data['duration'] === 'permanent' ? null : now()->addDays((int) $data['duration']);
                $relatedReport = $report ? $report($record) : null;

                app(MessagingModerator::class)->suspend($user, $until, auth()->user(), $data['note'] ?? null, $relatedReport);
                $relatedReport?->resolve(auth()->user());
            });
    }

    /**
     * @param  Closure(Model): ?User  $member
     */
    public static function liftAction(Closure $member): Action
    {
        return Action::make('liftSuspension')
            ->label('Lift suspension')
            ->icon('heroicon-o-arrow-uturn-left')
            ->visible(fn (Model $record): bool => self::canModerate($member($record)) && $member($record)->isMessagingSuspended())
            ->requiresConfirmation()
            ->action(function (Model $record) use ($member): void {
                $user = $member($record);
                abort_unless(self::canModerate($user), 403);

                app(MessagingModerator::class)->lift($user, auth()->user());
            });
    }

    private static function canModerate(?User $user): bool
    {
        return $user !== null && (bool) auth()->user()?->isSuperAdmin() && ! $user->isSuperAdmin();
    }
}
