<?php

namespace App\Jobs;

use App\Models\InformationRequest;
use App\Notifications\InformationRequestResolved;
use App\Services\ExpoPushService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Tells everyone who asked for something how their request turned out.
 */
class NotifyInformationRequestersJob implements ShouldQueue
{
    use Queueable;

    public function __construct(public int $informationRequestId) {}

    public function handle(ExpoPushService $push): void
    {
        $request = InformationRequest::with('player')->find($this->informationRequestId);

        if (! $request || $request->isOpen()) {
            return;
        }

        $notification = new InformationRequestResolved($request);

        $request->supporters()->chunkById(200, function ($users) use ($request, $notification, $push) {
            foreach ($users as $user) {
                $user->notify(new InformationRequestResolved($request));
            }

            $push->send(
                $users->pluck('expo_push_token')->filter()->values()->all(),
                $notification->headline(),
                $notification->message(),
                ['type' => 'information_request', 'information_request_id' => $request->id],
            );
        }, 'users.id', 'id');
    }
}
