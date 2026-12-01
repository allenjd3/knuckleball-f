<?php

use App\Livewire\MessagesInbox;
use App\Models\Conversation;
use App\Models\User;
use App\Services\MarketplaceService;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;

test('free members can find and message any member from the inbox', function () {
    $free = User::factory()->create();
    $other = User::factory()->create(['name' => 'Ruth Collector']);

    expect($free->isPro())->toBeFalse();

    Livewire::actingAs($free)->test(MessagesInbox::class)
        ->call('toggleComposer')
        ->set('search', 'ruth')
        ->assertSee('Ruth Collector')
        ->call('startConversation', $other->id)
        ->assertRedirect(Conversation::sole()->path());

    app(MarketplaceService::class)->sendMessage(Conversation::sole(), $free, 'Hello!');

    Livewire::actingAs($other)->test(MessagesInbox::class)->assertSee('Hello!');
});

test('member search skips yourself and members who are not approved', function () {
    $user = User::factory()->create(['name' => 'Sam One']);
    User::factory()->create(['name' => 'Sam Two']);
    User::factory()->create(['name' => 'Sam Three', 'published_at' => null]);
    User::factory()->create(['name' => 'Sam Four', 'published_at' => now()->addDay()]);

    $members = Livewire::actingAs($user)->test(MessagesInbox::class)->set('search', 'SAM')->get('members');

    expect($members->pluck('name')->all())->toBe(['Sam Two']);
});

test('search finds handles and treats wildcards as plain text', function () {
    $user = User::factory()->create();
    $other = User::factory()->create(['name' => 'Zed']);
    $other->update(['handle' => 'wax_king']);

    $component = Livewire::actingAs($user)->test(MessagesInbox::class);

    expect($component->set('search', '@wax_k')->get('members')->pluck('id')->all())->toBe([$other->id])
        ->and($component->set('search', '%%')->get('members'))->toBeEmpty()
        ->and($component->set('search', 'w')->get('members'))->toBeEmpty();
});

test('members cannot message themselves or unapproved members', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)->test(MessagesInbox::class)->call('startConversation', $user->id)->assertStatus(422);

    expect(fn () => Livewire::actingAs($user)->test(MessagesInbox::class)
        ->call('startConversation', User::factory()->create(['published_at' => null])->id))
        ->toThrow(ModelNotFoundException::class);

    expect(Conversation::count())->toBe(0);
});

test('a conversation stays out of the inbox until someone writes', function () {
    [$from, $to] = User::factory()->count(2)->create();
    $conversation = app(MarketplaceService::class)->conversationWith($from, $to);

    Sanctum::actingAs($to);
    $this->getJson(route('api.v1.conversations.index'))->assertJsonCount(0, 'data');

    app(MarketplaceService::class)->sendMessage($conversation, $from, 'Hi');
    $this->getJson(route('api.v1.conversations.index'))->assertJsonCount(1, 'data');
});

test('the api searches members without exposing emails or totals', function () {
    $user = User::factory()->create();
    User::factory()->count(12)->create(['name' => 'Pat Match']);

    $this->getJson(route('api.v1.members.index', ['q' => 'pat']))->assertUnauthorized();

    Sanctum::actingAs($user);
    $response = $this->getJson(route('api.v1.members.index', ['q' => 'pat']))->assertOk()->assertJsonCount(10, 'data')->assertJsonMissingPath('meta');

    expect(array_keys($response->json('data.0')))->toBe(['id', 'name', 'handle', 'profile_photo_url']);
    $this->getJson(route('api.v1.members.index', ['q' => 'p']))->assertJsonValidationErrors(['q']);
});
