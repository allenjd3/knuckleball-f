<?php

namespace App\Livewire;

use App\Actions\AddUserCard;
use App\Forms\Schema\CollectionItemForm;
use App\Models\UserCard;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\On;
use Livewire\Component;

class AddCollectionItem extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    #[On('open-add-item')]
    public function openAddItem(): void
    {
        $this->mountAction('addItem');
    }

    public function addItemAction(): Action
    {
        return Action::make('addItem')
            ->label('Add Item')
            ->modalHeading('Add to My Collection')
            ->modalSubmitActionLabel('Add Item')
            ->authorize(fn (): bool => (bool) auth()->user()?->can('create', UserCard::class))
            ->schema(CollectionItemForm::schema())
            ->action(function (array $data): void {
                app(AddUserCard::class)->execute(auth()->user(), $data);

                $this->dispatch('collection-updated');

                Notification::make()->title('Added to My Collection')->success()->send();
            });
    }

    public function render(): View
    {
        return view('livewire.add-collection-item');
    }
}
