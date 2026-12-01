<?php

use App\Models\Player;
use App\Models\PostalMail;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;

test('most likely returns is a pro feature', function () {
    Sanctum::actingAs(User::factory()->create());

    $this->getJson(route('api.v1.trends.most-likely-returns'))
        ->assertForbidden()
        ->assertJsonPath('upgrade_required', true);
});

test('pro members get the ranked most likely returns queue', function () {
    $player = Player::factory()->create();
    PostalMail::factory()->create(['signer_id' => $player->signer->id, 'date_sent' => now()->subDays(20), 'returned_date' => now()->subDays(5)]);

    Sanctum::actingAs(User::factory()->create(['pro_expires_at' => now()->addMonth()]));

    $this->getJson(route('api.v1.trends.most-likely-returns'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.player.id', $player->id)
        ->assertJsonPath('data.0.confidence.score', 67);
});

test('expired pro members lose access', function () {
    Sanctum::actingAs(User::factory()->create(['pro_expires_at' => now()->subDay()]));

    $this->getJson(route('api.v1.trends.most-likely-returns'))->assertForbidden();
});

test('recent returns feed is public', function () {
    $player = Player::factory()->create();
    PostalMail::factory()->create(['signer_id' => $player->signer->id, 'date_sent' => now()->subDays(20), 'returned_date' => now()->subDays(5)]);

    $this->getJson(route('api.v1.trends.recent-returns'))
        ->assertSuccessful()
        ->assertJsonPath('data.0.player.id', $player->id)
        ->assertJsonPath('data.0.status', 'returned')
        ->assertJsonPath('data.0.turnaround_days', 15);
});

test('members can log in from the app and receive a token', function () {
    $user = User::factory()->create(['email' => 'collector@example.com']);

    $response = $this->postJson(route('api.v1.auth.login'), [
        'email' => 'collector@example.com', 'password' => 'password', 'device_name' => 'iPhone',
    ])->assertSuccessful()
        ->assertJsonPath('user.id', $user->id)
        ->assertJsonPath('user.is_pro', false)
        ->assertJsonPath('user.remaining_free_scans', 50);

    expect($response->json('token'))->toBeString()
        ->and($user->fresh()->revenuecat_app_user_id)->toStartWith('kb_');

    $this->withToken($response->json('token'))->getJson(route('api.v1.me'))->assertJsonPath('data.id', $user->id);
});

test('login rejects bad credentials', function () {
    User::factory()->create(['email' => 'collector@example.com']);

    $this->postJson(route('api.v1.auth.login'), ['email' => 'collector@example.com', 'password' => 'nope', 'device_name' => 'iPhone'])
        ->assertJsonValidationErrors(['email']);
});

test('members can register and clear an expo push token', function () {
    $user = User::factory()->create();
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.auth.push-token'), ['expo_push_token' => 'not-a-token'])
        ->assertJsonValidationErrors(['expo_push_token']);

    $this->postJson(route('api.v1.auth.push-token'), ['expo_push_token' => 'ExponentPushToken[abc123]'])
        ->assertSuccessful()->assertJsonPath('registered', true);
    expect($user->fresh()->expo_push_token)->toBe('ExponentPushToken[abc123]');

    $this->postJson(route('api.v1.auth.push-token'), ['expo_push_token' => null])->assertJsonPath('registered', false);
    expect($user->fresh()->expo_push_token)->toBeNull();
});

test('profile endpoints return sent mail, returns and stats', function () {
    $user = User::factory()->create();
    $pending = PostalMail::factory()->for($user)->unReturned()->create();
    $returned = PostalMail::factory()->for($user)->returned()->create();

    Sanctum::actingAs($user);

    $this->getJson(route('api.v1.me.mail'))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $pending->id);
    $this->getJson(route('api.v1.me.mail', ['status' => 'returned']))->assertJsonCount(1, 'data')->assertJsonPath('data.0.id', $returned->id);
    $this->getJson(route('api.v1.me.stats'))->assertSuccessful()->assertJsonPath('data.collection.total_cards', 0);
});

test('the api pins returns, searches them and lists pinned returns', function () {
    $user = User::factory()->create();
    $ripken = Player::factory()->create(['name' => 'Cal Ripken Jr.']);
    $return = PostalMail::factory()->for($user)->returned()->create(['signer_id' => $ripken->signer->id]);
    PostalMail::factory()->for($user)->returned()->create();
    $failed = PostalMail::factory()->for($user)->failed()->create();
    $someoneElses = PostalMail::factory()->returned()->create();

    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.me.mail.pin', $return))->assertSuccessful()->assertJsonPath('data.is_pinned', true);
    $this->postJson(route('api.v1.me.mail.pin', $failed))->assertUnprocessable();
    $this->postJson(route('api.v1.me.mail.pin', $someoneElses))->assertForbidden();

    $this->getJson(route('api.v1.me.mail', ['status' => 'returned', 'q' => 'ripken']))
        ->assertJsonCount(1, 'data')->assertJsonPath('data.0.is_pinned', true);
    $this->getJson(route('api.v1.me.mail', ['status' => 'pinned']))->assertJsonCount(1, 'data');
    $this->getJson(route('api.v1.me.stats'))->assertJsonCount(1, 'data.pinned_returns');
});

test('people can create an account from the app and are signed in', function () {
    $response = $this->postJson(route('api.v1.auth.register'), [
        'name' => 'New Collector',
        'email' => 'new@example.com',
        'password' => 'a-strong-passphrase-123',
        'password_confirmation' => 'a-strong-passphrase-123',
        'device_name' => 'iPhone',
    ])->assertCreated()
        ->assertJsonPath('user.name', 'New Collector')
        ->assertJsonPath('user.is_pro', false);

    $user = User::where('email', 'new@example.com')->sole();
    expect($user->hasVerifiedEmail())->toBeFalse()
        ->and($user->isPublished())->toBeFalse()
        ->and($user->published_at)->not->toBeNull()
        ->and(Hash::check('a-strong-passphrase-123', $user->password))->toBeTrue();

    $this->withToken($response->json('token'))->getJson(route('api.v1.me'))->assertJsonPath('data.email', 'new@example.com');
});

test('app sign-up validates like the website', function () {
    User::factory()->create(['email' => 'taken@example.com']);

    $this->postJson(route('api.v1.auth.register'), [
        'name' => '',
        'email' => 'taken@example.com',
        'password' => 'one-password-123',
        'password_confirmation' => 'different-password-123',
        'device_name' => 'iPhone',
    ])->assertJsonValidationErrors(['name', 'email', 'password'])
        ->assertJsonPath('errors.email.0', 'That email already has a Knuckleball account. Try signing in instead.');
});

test('app sign-up is rate limited', function () {
    foreach (range(1, 5) as $i) {
        $this->postJson(route('api.v1.auth.register'), ['name' => "User {$i}", 'email' => "user{$i}@example.com", 'password' => 'a-strong-passphrase-123', 'password_confirmation' => 'a-strong-passphrase-123', 'device_name' => 'iPhone'])->assertCreated();
    }

    $this->postJson(route('api.v1.auth.register'), ['name' => 'Sixth', 'email' => 'six@example.com', 'password' => 'a-strong-passphrase-123', 'password_confirmation' => 'a-strong-passphrase-123', 'device_name' => 'iPhone'])
        ->assertTooManyRequests();
});

test('the default profile photo is a format the app can draw', function () {
    Sanctum::actingAs(User::factory()->create(['name' => 'James Allen']));

    $photoUrl = $this->getJson(route('api.v1.me'))->assertSuccessful()->json('data.profile_photo_url');

    expect($photoUrl)->toContain('format=png');
});
