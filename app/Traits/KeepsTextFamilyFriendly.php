<?php

namespace App\Traits;

use App\Services\LanguageFilter;
use Filament\Notifications\Notification;
use Illuminate\Validation\ValidationException;

/**
 * Refuses offensive language in text that other members can see. Only changed
 * text is checked, so older records can still be edited.
 */
trait KeepsTextFamilyFriendly
{
    protected static function bootKeepsTextFamilyFriendly(): void
    {
        static::saving(function (self $model): void {
            foreach ($model->familyFriendlyAttributes() as $attribute) {
                if (! $model->isDirty($attribute) || ! app(LanguageFilter::class)->isOffensive($model->{$attribute})) {
                    continue;
                }

                $message = 'Knuckleball is family friendly. Please reword that and try again.';

                if (! app()->runningInConsole() && request()->hasSession()) {
                    Notification::make()->title($message)->danger()->send();
                }

                throw ValidationException::withMessages([$attribute => $message]);
            }
        });
    }

    /**
     * @return array<int, string>
     */
    abstract protected function familyFriendlyAttributes(): array;
}
