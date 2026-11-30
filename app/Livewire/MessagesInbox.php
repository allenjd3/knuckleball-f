<?php

namespace App\Livewire;

use App\Models\Conversation;
use Livewire\Attributes\Computed;
use Livewire\Component;

class MessagesInbox extends Component
{
    #[Computed]
    public function conversations()
    {
        $user = auth()->user();

        return Conversation::query()
            ->forUser($user)
            ->with(['participants', 'latestMessage.user', 'userCard.cardSet', 'userCard.player'])
            ->orderByDesc('last_message_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (Conversation $conversation) => [
                'conversation' => $conversation,
                'other' => $conversation->otherParticipant($user),
                'unread' => $conversation->unreadCountFor($user),
            ]);
    }

    public function render()
    {
        return view('livewire.messages-inbox');
    }
}
