<?php

use App\Actions\Jetstream\DeleteUser;
use App\Enums\SocialProvider;
use App\Jobs\RevokeAppleToken;
use App\Models\SocialAccount;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Laravel\Socialite\Two\User as ProviderUser;

beforeEach(function () {
    Notification::fake();
    config([
        'services.google.client_id' => 'g', 'services.google.client_secret' => 's',
        'services.apple.client_id' => 'a', 'services.apple.private_key' => 'k',
    ]);
});

function providerUser(array $overrides = []): ProviderUser
{
    $data = ['id' => 'p-1', 'name' => 'Pat Collector', 'email' => 'pat@example.com', 'email_verified' => true, ...$overrides];

    return (new ProviderUser)->setRaw(['email_verified' => $data['email_verified']])
        ->map(['id' => $data['id'], 'name' => $data['name'], 'email' => $data['email']])
        ->setRefreshToken($data['refresh'] ?? null);
}

/**
 * Walks the browser through one sign-in and returns the final response.
 */
function signInThrough($test, ProviderUser $profile, string $provider = 'google', string $start = 'social.redirect', array $query = [], ?string $state = null)
{
    $sent = null;
    $driver = Mockery::mock(AbstractProvider::class);
    $driver->shouldReceive('stateless', 'setNonce')->andReturnSelf();
    $driver->shouldReceive('with')->andReturnUsing(function (array $parameters) use (&$sent, $driver) {
        $sent = $parameters['state'];

        return $driver;
    });
    $driver->shouldReceive('redirect')->andReturn(redirect('https://provider.test'));
    $driver->shouldReceive('user')->andReturn($profile);
    Socialite::shouldReceive('driver')->with($provider)->andReturn($driver);

    $cookie = $test->get(route($start, ['provider' => $provider, ...$query]))->assertRedirect()->getCookie('social_sign_in');

    return $test->withCookie('social_sign_in', $cookie->getValue())
        ->get(route('social.callback', ['provider' => $provider, 'code' => 'c', 'state' => $state ?? $sent]));
}

test('a new person joins with a confirmed email and is signed in', function () {
    signInThrough($this, providerUser())->assertRedirect('/players');

    $user = User::sole();
    expect($user)->email->toBe('pat@example.com')->name->toBe('Pat Collector')
        ->and($user->isPublished())->toBeTrue()
        ->and(SocialAccount::sole()->provider)->toBe(SocialProvider::Google);
    $this->assertAuthenticatedAs($user);
});

test('coming back signs in the same member even if their email changed', function () {
    $user = User::factory()->create();
    $user->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'p-1']);

    signInThrough($this, providerUser(['email' => 'other@example.com']));

    $this->assertAuthenticatedAs($user);
    expect(User::count())->toBe(1);
});

test('an existing member is never linked by email alone', function () {
    User::factory()->create(['email' => 'Pat@Example.com']);

    signInThrough($this, providerUser())->assertRedirect(route('login'))->assertSessionHasErrors('email');

    $this->assertGuest();
    expect(SocialAccount::count())->toBe(0);
});

test('unconfirmed, missing and throwaway emails are refused', function (array $profile) {
    signInThrough($this, providerUser($profile))->assertRedirect(route('login'))->assertSessionHasErrors('email');
    expect(User::count())->toBe(0);
})->with([
    'unconfirmed' => [['email_verified' => false]],
    'missing' => [['email' => null]],
    'throwaway' => [['email' => 'x@mailinator.com']],
    'no id' => [['id' => null]],
]);

test('a reserved or offensive provider name is replaced', function (string $name) {
    signInThrough($this, providerUser(['name' => $name]));
    expect(User::sole()->name)->toBe('Collector');
})->with(['Knuckleball Support', 'Shit Head', '']);

test('a forged or borrowed callback is refused', function () {
    signInThrough($this, providerUser(), state: 'forged')->assertRedirect(route('login'));
    $this->assertGuest();

    $this->get(route('social.callback', ['provider' => 'google', 'code' => 'c', 'state' => 'x']))->assertRedirect(route('login'));
    expect(User::count())->toBe(0);
});

test('two-factor members still enter their code', function () {
    $user = User::factory()->create(['two_factor_secret' => encrypt('x'), 'two_factor_confirmed_at' => now()]);
    $user->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'p-1']);

    signInThrough($this, providerUser())->assertRedirect(route('two-factor.login'));
    $this->assertGuest();
});

test('members connect and disconnect from settings', function () {
    $user = User::factory()->create(['email' => 'pat@example.com']);

    signInThrough($this->actingAs($user), providerUser(), start: 'social.connect')->assertRedirect(route('profile.show'));
    expect($user->socialAccounts()->count())->toBe(1);
    $this->get(route('profile.show'))->assertSee('Connected accounts')->assertSee('Disconnect');

    $this->delete(route('social.disconnect', 'google'))->assertRedirect(route('profile.show'));
    expect($user->socialAccounts()->count())->toBe(0);
});

test('a provider account cannot be connected to two members', function () {
    User::factory()->create()->socialAccounts()->create(['provider' => 'google', 'provider_user_id' => 'p-1']);
    $user = User::factory()->create();

    signInThrough($this->actingAs($user), providerUser(), start: 'social.connect')->assertRedirect(route('profile.show'));
    expect($user->socialAccounts()->count())->toBe(0);
});

test('apple answers by post without touching the session', function () {
    $response = $this->post('auth/apple/callback', ['code' => 'c', 'state' => 's'])->assertStatus(303);

    expect($response->headers->get('Location'))->toContain('auth/apple/callback?relay=')->not->toContain('code=')
        ->and(collect($response->headers->getCookies())->map->getName())->not->toContain(config('session.cookie'));
});

test('deleting an account revokes apple access', function () {
    Queue::fake();
    $user = User::factory()->create();
    $user->socialAccounts()->create(['provider' => 'apple', 'provider_user_id' => 'p-1', 'refresh_token' => 'secret']);

    app(DeleteUser::class)->delete($user);

    Queue::assertPushed(RevokeAppleToken::class, fn ($job) => $job->refreshToken === 'secret');
    expect(SocialAccount::count())->toBe(0);
});

test('apple refresh tokens are stored encrypted', function () {
    signInThrough($this, providerUser(['refresh' => 'secret-token']), 'apple');

    expect(SocialAccount::sole()->refresh_token)->toBe('secret-token')
        ->and(DB::table('social_accounts')->value('refresh_token'))->not->toContain('secret-token');
});

test('the app signs in with a code that only works with its own secret', function () {
    $start = $this->postJson(route('api.v1.auth.social.start', 'google'))->assertOk()->json('data');
    $location = signInThrough($this, providerUser(), query: ['app' => $start['request_id']])->headers->get('Location');
    expect($location)->toStartWith('knuckleball://auth?code=');
    $this->assertGuest();

    $code = str($location)->after('code=')->toString();
    $other = $this->postJson(route('api.v1.auth.social.start', 'google'))->json('data');
    $body = ['request_id' => $start['request_id'], 'secret' => $start['secret'], 'code' => $code, 'device_name' => 'iPhone'];

    $this->postJson(route('api.v1.auth.social.exchange'), [...$body, 'secret' => $other['secret']])->assertJsonValidationErrors(['code']);
    $this->postJson(route('api.v1.auth.social.exchange'), $body)->assertJsonValidationErrors(['code']);
});

test('a good code works once', function () {
    $start = $this->postJson(route('api.v1.auth.social.start', 'google'))->json('data');
    $code = str(signInThrough($this, providerUser(), query: ['app' => $start['request_id']])->headers->get('Location'))->after('code=')->toString();
    $body = ['request_id' => $start['request_id'], 'secret' => $start['secret'], 'code' => $code, 'device_name' => 'iPhone'];

    $this->postJson(route('api.v1.auth.social.exchange'), $body)->assertOk()->assertJsonPath('user.email', 'pat@example.com')->assertJsonPath('user.email_verified', true);
    $this->postJson(route('api.v1.auth.social.exchange'), $body)->assertJsonValidationErrors(['code']);
});

test('providers stay hidden until they are set up', function () {
    $this->getJson(route('api.v1.auth.providers'))->assertJsonCount(2, 'data');
    $this->get(route('login'))->assertSee('Continue with Google')->assertSee('Continue with Apple');

    config(['services.google.client_id' => null, 'services.apple.client_id' => null]);
    $this->getJson(route('api.v1.auth.providers'))->assertJsonCount(0, 'data');
    $this->get(route('login'))->assertDontSee('Continue with');
    $this->get(route('register'))->assertDontSee('Continue with');
    $this->get(route('social.redirect', 'google'))->assertNotFound();
    $this->get('auth/facebook/redirect')->assertNotFound();
});

test('google really receives the state and callback address', function () {
    $location = $this->get(route('social.redirect', 'google'))->headers->get('Location');

    expect($location)->toStartWith('https://accounts.google.com/')->toContain('state=')->toContain(rawurlencode('/auth/google/callback'));
});
