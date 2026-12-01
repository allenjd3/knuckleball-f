<?php

namespace App\Notifications;

use App\Enums\InformationRequestStatus;
use App\Enums\InformationRequestType;
use App\Models\InformationRequest;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;

class InformationRequestResolved extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly InformationRequest $request) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function headline(): string
    {
        return $this->request->status === InformationRequestStatus::Fulfilled ? 'Your request was added' : 'Update on your request';
    }

    public function message(): string
    {
        $name = $this->request->displayName();

        if ($this->request->status === InformationRequestStatus::Declined) {
            return "We couldn't add what you asked for ({$name}): {$this->request->decline_reason}";
        }

        return $this->request->type === InformationRequestType::Address
            ? "An address for {$name} is now on Knuckleball."
            : "{$name} is now on Knuckleball.";
    }

    public function toDatabase(object $notifiable): array
    {
        return [
            'type' => 'information_request',
            'information_request_id' => $this->request->id,
            'message' => $this->message(),
            'path' => $this->request->player?->path() ?? route('requests.index'),
        ];
    }
}
