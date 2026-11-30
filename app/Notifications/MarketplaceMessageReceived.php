<?php

namespace App\Notifications;

use App\Models\Message;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;

class MarketplaceMessageReceived extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly Message $message) {}

    public function via(object $notifiable): array
    {
        return ['database'];
    }

    public function toDatabase(object $notifiable): array
    {
        $this->message->loadMissing('user');

        return [
            'type' => 'marketplace_message',
            'sender_name' => $this->message->user->name,
            'excerpt' => Str::limit($this->message->body, 80),
            'conversation_path' => route('messages.show', $this->message->conversation_id),
        ];
    }
}
