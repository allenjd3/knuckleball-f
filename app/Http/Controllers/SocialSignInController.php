<?php

namespace App\Http\Controllers;

use App\Enums\SocialProvider;
use App\Exceptions\SocialSignInException;
use App\Models\User;
use App\Services\SocialSignIn;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Cookie;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Symfony\Component\HttpFoundation\RedirectResponse as SymfonyRedirect;
use Throwable;

class SocialSignInController extends Controller
{
    private const COOKIE = 'social_sign_in';

    private const MINUTES = 10;

    public function __construct(private SocialSignIn $signIn) {}

    public function redirect(Request $request, SocialProvider $provider): SymfonyRedirect
    {
        abort_unless($provider->isEnabled(), 404);

        $appRequest = $request->string('app')->toString();
        abort_if($appRequest !== '' && ! Cache::has("social-app:{$appRequest}"), 404);

        return $this->begin($provider, ['app' => $appRequest ?: null]);
    }

    public function connect(Request $request, SocialProvider $provider): SymfonyRedirect
    {
        abort_unless($provider->isEnabled(), 404);

        return $this->begin($provider, ['connect' => $request->user()->id]);
    }

    public function disconnect(Request $request, SocialProvider $provider): RedirectResponse
    {
        $request->user()->socialAccounts()->where('provider', $provider->value)->get()->each->delete();

        session()->flash('flash.banner', "{$provider->label()} is disconnected.");

        return redirect()->route('profile.show');
    }

    /**
     * Apple answers with a cross-site POST, which arrives without the session.
     * Hand it to the normal callback so members are not signed out.
     */
    public function relay(Request $request): RedirectResponse
    {
        $key = Str::random(40);
        Cache::put("social-relay:{$key}", $request->only(['code', 'state', 'user', 'error']), now()->addMinutes(2));

        return redirect()->to(route('social.callback', ['provider' => SocialProvider::Apple->value, 'relay' => $key]), 303);
    }

    public function callback(Request $request, SocialProvider $provider): RedirectResponse
    {
        abort_unless($provider->isEnabled(), 404);

        if ($request->filled('relay')) {
            $request->merge((array) Cache::pull('social-relay:' . $request->string('relay'), []));
        }

        $attempt = json_decode((string) $request->cookie(self::COOKIE), true) ?: [];
        Cookie::queue(Cookie::forget(self::COOKIE));

        try {
            $profile = $this->profile($request, $provider, $attempt);

            return match (true) {
                isset($attempt['connect']) => $this->finishConnect($request, $provider, $profile, (int) $attempt['connect']),
                isset($attempt['app']) => $this->finishApp($this->signIn->userFor($provider, $profile, $request->ip()), $attempt['app']),
                default => $this->finishWeb($request, $this->signIn->userFor($provider, $profile, $request->ip())),
            };
        } catch (SocialSignInException $exception) {
            return $this->fail($attempt, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);

            return $this->fail($attempt, "{$provider->label()} sign-in didn't work. Please try again.");
        }
    }

    /**
     * @param  array<string, mixed>  $context
     */
    private function begin(SocialProvider $provider, array $context): SymfonyRedirect
    {
        $attempt = [...array_filter($context), 'provider' => $provider->value, 'state' => Str::random(40), 'nonce' => Str::random(40)];

        Cookie::queue(Cookie::make(self::COOKIE, (string) json_encode($attempt), self::MINUTES, '/', null, request()->isSecure(), true, false, 'lax'));

        return $this->driver($provider, $attempt)->with(['state' => $attempt['state']])->redirect();
    }

    /**
     * @param  array<string, mixed>  $attempt
     */
    private function driver(SocialProvider $provider, array $attempt): mixed
    {
        $driver = Socialite::driver($provider->value)->stateless();

        return $provider === SocialProvider::Apple ? $driver->setNonce($attempt['nonce']) : $driver;
    }

    /**
     * @param  array<string, mixed>  $attempt
     */
    private function profile(Request $request, SocialProvider $provider, array $attempt): mixed
    {
        $isSameBrowser = ($attempt['provider'] ?? null) === $provider->value
            && filled($attempt['state'] ?? null)
            && hash_equals($attempt['state'], (string) $request->input('state'));

        if (! $isSameBrowser) {
            throw new SocialSignInException('That sign-in link expired. Please try again.');
        }

        if ($request->filled('error') || ! $request->filled('code')) {
            throw new SocialSignInException("{$provider->label()} sign-in was canceled.");
        }

        return $this->driver($provider, $attempt)->user();
    }

    private function finishConnect(Request $request, SocialProvider $provider, mixed $profile, int $userId): RedirectResponse
    {
        if ($request->user()?->id !== $userId) {
            throw new SocialSignInException('Sign in again to connect your account.');
        }

        $this->signIn->connect($request->user(), $provider, $profile);
        session()->flash('flash.banner', "{$provider->label()} is connected.");

        return redirect()->route('profile.show');
    }

    private function finishApp(User $user, string $appRequest): RedirectResponse
    {
        if ($user->hasEnabledTwoFactorAuthentication()) {
            throw new SocialSignInException('Your account uses two-factor sign-in. Use your email and password in the app.');
        }

        $code = Str::random(64);
        Cache::put('social-app-code:' . hash('sha256', $code), ['user' => $user->id, 'request' => $appRequest], now()->addMinutes(2));

        return redirect()->away('knuckleball://auth?code=' . $code);
    }

    private function finishWeb(Request $request, User $user): RedirectResponse
    {
        if ($user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => true]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user, remember: true);
        $request->session()->regenerate();

        return redirect()->intended(config('fortify.home'));
    }

    /**
     * @param  array<string, mixed>  $attempt
     */
    private function fail(array $attempt, string $message): RedirectResponse
    {
        if (isset($attempt['app'])) {
            return redirect()->away('knuckleball://auth?error=' . rawurlencode($message));
        }

        if (isset($attempt['connect'])) {
            session()->flash('flash.banner', $message);
            session()->flash('flash.bannerStyle', 'danger');

            return redirect()->route('profile.show');
        }

        return redirect()->route('login')->withErrors(['email' => $message]);
    }
}
