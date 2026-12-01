<?php

namespace App\Livewire;

use App\Forms\Schema\PlayerRequestForm;
use App\Models\InformationRequest;
use App\Services\InformationRequestService;
use Filament\Actions\Action;
use Filament\Actions\Concerns\InteractsWithActions;
use Filament\Actions\Contracts\HasActions;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Component;

class MyRequests extends Component implements HasActions, HasForms
{
    use InteractsWithActions;
    use InteractsWithForms;

    /**
     * @return Collection<int, InformationRequest>
     */
    #[Computed]
    public function requests(): Collection
    {
        return auth()->user()
            ->informationRequests()
            ->with(['player', 'category'])
            ->withCount('supporters')
            ->orderByRaw("CASE status WHEN 'open' THEN 0 ELSE 1 END")
            ->latest('information_requests.updated_at')
            ->limit(100)
            ->get();
    }

    public function requestPlayerAction(): Action
    {
        return Action::make('requestPlayer')
            ->label('Request a player')
            ->authorize(fn () => auth()->user()?->can('create', InformationRequest::class))
            ->schema(PlayerRequestForm::schema())
            ->action(function (array $data) {
                try {
                    PlayerRequestForm::submit(auth()->user(), $data);
                } catch (ValidationException $exception) {
                    Notification::make()->title($exception->getMessage())->warning()->send();

                    return;
                }

                unset($this->requests);
                Notification::make()->title('Request sent. We\'ll let you know.')->success()->send();
            });
    }

    public function withdraw(int $requestId, InformationRequestService $service): void
    {
        $request = auth()->user()->informationRequests()->findOrFail($requestId);

        $service->withdraw(auth()->user(), $request);
        unset($this->requests);
    }

    public function render(): View
    {
        return view('livewire.my-requests')->layout('layouts.app');
    }
}
