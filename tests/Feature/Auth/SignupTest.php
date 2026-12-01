<?php

use App\Actions\Fortify\CreateNewUser;
use App\Filament\Resources\UserResource\Pages\ListUsers;
use App\Models\Address;
use App\Models\User;
use App\Services\CardScanService;
use App\Services\MarketplaceService;
use App\Services\MessagingModerator;
use App\Support\CanonicalEmail;
use Filament\Facades\Filament;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use RyanChandler\LaravelCloudflareTurnstile\Facades\Turnstile;

function signupData(array $overrides = []): array
{
    return [
        'name' => 'New Collector', 'email' => 'new@example.com', 'password' => 'a-strong-passphrase-123',
        'password_confirmation' => 'a-strong-passphrase-123', 'device_name' => 'iPhone', ...$overrides,
    ];
}

beforeEach(fn () => Notification::fake());

test('joining sends a confirmation link that works without signing in', function () {
    $this->postJson(route('api.v1.auth.register'), signupData())->assertCreated()->assertJsonPath('user.email_verified', false);
    $user = User::sole();

    Notification::assertSentTo($user, VerifyEmail::class, function (VerifyEmail $mail) use ($user) {
        $url = $mail->toMail($user)->actionUrl;
        auth()->forgetGuards();
        $this->get($url)->assertRedirect(route('home'));

        return true;
    });

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue()->and($user->fresh()->isPublished())->toBeTrue();
});

test('a confirmation link cannot be altered or reused for a new address', function () {
    $user = User::factory()->unverified()->create();
    $url = URL::temporarySignedRoute('email.confirm', now()->addDay(), ['user' => $user->id, 'hash' => sha1($user->email)]);

    $this->get($url . 'x')->assertForbidden();
    $user->update(['email' => 'changed@example.com']);
    $this->get($url)->assertForbidden();
    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
});

test('unconfirmed members cannot see addresses, post, scan or message', function () {
    $user = User::factory()->unverified()->create();
    $other = User::factory()->create();

    expect($user->can('viewAny', Address::class))->toBeFalse()
        ->and(fn () => $user->comments()->create(['body' => 'Hi']))->toThrow(ValidationException::class)
        ->and(fn () => app(MarketplaceService::class)->conversationWith($user, $other))->toThrow(Exception::class, 'Confirm your email')
        ->and(fn () => app(CardScanService::class)->scan($user, UploadedFile::fake()->image('a.jpg')))->toThrow(Exception::class)
        ->and(User::messageableBy($other, $user->name)->exists())->toBeFalse();

    $this->actingAs($user)->get(route('users.feed'))->assertSee('Confirm your email');
    $this->actingAs($other)->get(route('users.feed'))->assertDontSee('Confirm your email');
});

test('members can ask for another link', function () {
    $user = User::factory()->unverified()->create();
    Sanctum::actingAs($user);

    $this->postJson(route('api.v1.verification.send'))->assertNoContent();
    Notification::assertSentTo($user, VerifyEmail::class);
});

test('throwaway and duplicate inboxes are refused', function (string $email) {
    User::factory()->create(['email' => 'jdoe@gmail.com']);

    $this->postJson(route('api.v1.auth.register'), signupData(['email' => $email]))->assertJsonValidationErrors(['email']);
    expect(User::count())->toBe(1);
})->with(['x@mailinator.com', 'x@sub.mailinator.com', 'J.Doe+cards@gmail.com', 'jdoe@googlemail.com']);

test('canonical emails leave other providers alone', function () {
    expect(CanonicalEmail::from('A.b+c@Example.com'))->toBe('a.b+c@example.com')
        ->and(CanonicalEmail::from('A.b+c@Gmail.com'))->toBe('ab@gmail.com');
});

test('a permanently suspended member cannot come back with the same inbox', function () {
    $admin = User::factory()->isSuperAdmin()->create();
    $user = User::factory()->create(['email' => 'bad.actor@gmail.com']);
    app(MessagingModerator::class)->suspend($user, null, $admin);
    $user->delete();

    $this->postJson(route('api.v1.auth.register'), signupData(['email' => 'badactor+new@gmail.com']))->assertJsonValidationErrors(['email']);
    expect(DB::table('blocked_emails')->value('email_hash'))->not->toContain('@');
});

test('members cannot pose as the team', function (string $name, bool $allowed) {
    $response = $this->postJson(route('api.v1.auth.register'), signupData(['name' => $name]));

    $allowed ? $response->assertCreated() : $response->assertJsonValidationErrors(['name']);
})->with([
    ['Knuckleball Support', false], ['KnuckIe Ball Fan', true], ['Knuckle-Ball', false], ['Admin', false], ['Site Moderator', false], ['Support', false],
    ['Administer Jones', true], ['Phil Niekro Fan', true], ['Team Collector', true],
]);

test('editing your profile still works and admins may use reserved names', function () {
    $user = User::factory()->create();
    $user->update(['bio' => 'Hi']);
    User::factory()->isSuperAdmin()->create(['name' => 'Knuckleball']);

    expect($user->fresh()->bio)->toBe('Hi')->and(fn () => $user->update(['handle' => 'knuckleball_help']))->toThrow(ValidationException::class);
});

test('weak passwords and filled trap fields are refused', function () {
    $this->postJson(route('api.v1.auth.register'), signupData(['password' => 'password', 'password_confirmation' => 'password']))->assertJsonValidationErrors(['password']);
    $this->postJson(route('api.v1.auth.register'), signupData(['website' => 'x']))->assertJsonValidationErrors(['website']);
});

test('website sign-ups are limited per network and need the bot check', function () {
    Turnstile::fake();
    $join = fn (int $i) => app(CreateNewUser::class)->create(signupData(['email' => "u{$i}@example.com", 'cf-turnstile-response' => Turnstile::dummy()]));
    foreach (range(1, 6) as $i) {
        expect(fn () => app(CreateNewUser::class)->create(signupData(['password_confirmation' => 'typo'])))->toThrow(ValidationException::class);
    }
    foreach (range(1, 5) as $i) {
        $join($i);
    }

    expect(fn () => $join(6))->toThrow(ValidationException::class, 'Too many sign-ups')
        ->and(User::count())->toBe(5);
});

test('changing email needs a new confirmation', function () {
    $user = User::factory()->create();
    $this->actingAs($user)->put(route('user-profile-information.update'), ['name' => $user->name, 'email' => 'moved@example.com']);

    expect($user->fresh())->email->toBe('moved@example.com')->hasVerifiedEmail()->toBeFalse();
    Notification::assertSentTo($user, VerifyEmail::class);
});

test('admins see member emails', function () {
    $this->actingAs(User::factory()->isSuperAdmin()->create());
    Filament::setCurrentPanel(Filament::getPanel('cp'));
    User::factory()->create(['email' => 'seen@example.com']);

    Livewire::test(ListUsers::class)->assertSee('seen@example.com');
});
