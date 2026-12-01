<?php

namespace App\Livewire;

use App\Enums\MessagePrivacy;
use App\Exceptions\MarketplaceException;
use App\Models\Conversation;
use App\Models\User;
use App\Services\MarketplaceService;
use App\Services\MessageSafetyService;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Computed;
use Livewire\Component;

class MessagesInbox extends Component
{
    public bool $composing = false;

    public string $search = '';

    public string $error = '';

    public bool $settingsOpen = false;

    public string $messagePrivacy = 'everyone';

    public function mount(): void
    {
        $this->messagePrivacy = (auth()->user()->message_privacy ?? MessagePrivacy::Everyone)->value;
    }

    #[Computed]
    public function conversations()
    {
        $user = auth()->user();

        return Conversation::query()
            ->forUser($user)
            ->started()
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

    /**
     * @return EloquentCollection<int, User>
     */
    #[Computed]
    public function members(): EloquentCollection
    {
        if (mb_strlen(trim($this->search)) < 2) {
            return new EloquentCollection;
        }

        return User::query()->messageableBy(auth()->user(), $this->search)->limit(10)->get();
    }

    public function toggleComposer(): void
    {
        $this->composing = ! $this->composing;
        $this->reset('search');
    }

    public function startConversation(int $userId, MarketplaceService $marketplace): void
    {
        $member = User::query()->whereNotNull('email_verified_at')->whereNotNull('published_at')->where('published_at', '<=', now())->findOrFail($userId);

        abort_if($member->is(auth()->user()), 422);
        abort_unless(RateLimiter::attempt('start-conversation:' . auth()->id(), 30, fn () => true), 429);

        try {
            $this->redirect($marketplace->conversationWith(auth()->user(), $member)->path());
        } catch (MarketplaceException $exception) {
            $this->error = $exception->getMessage();
        }
    }

    public function updatedMessagePrivacy(string $value, MessageSafetyService $safety): void
    {
        $this->validate(['messagePrivacy' => ['required', Rule::enum(MessagePrivacy::class)]]);

        $safety->updatePrivacy(auth()->user(), MessagePrivacy::from($value));
    }

    /**
     * @return EloquentCollection<int, User>
     */
    #[Computed]
    public function blockedMembers(): EloquentCollection
    {
        return auth()->user()->blockedUsers()->orderBy('name')->get();
    }

    public function unblock(int $userId, MessageSafetyService $safety): void
    {
        $safety->unblock(auth()->user(), User::findOrFail($userId));
        unset($this->blockedMembers);
    }

    public function render()
    {
        return view('livewire.messages-inbox');
    }
}
