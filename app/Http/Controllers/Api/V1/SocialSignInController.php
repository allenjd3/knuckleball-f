<?php

namespace App\Http\Controllers\Api\V1;

use App\Enums\SocialProvider;
use App\Http\Controllers\Controller;
use App\Http\Resources\V1\UserProfileResource;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Lets the app sign in through the browser. The code that comes back only
 * works together with a secret the app was given before it opened.
 */
class SocialSignInController extends Controller
{
    public function index(): JsonResponse
    {
        return response()->json(['data' => array_map(
            fn (SocialProvider $provider): array => ['value' => $provider->value, 'label' => $provider->label()],
            SocialProvider::enabled(),
        )]);
    }

    public function start(SocialProvider $provider): JsonResponse
    {
        abort_unless($provider->isEnabled(), 404);

        $id = Str::random(40);
        $secret = Str::random(64);
        Cache::put("social-app:{$id}", hash('sha256', $secret), now()->addMinutes(10));

        return response()->json(['data' => [
            'request_id' => $id,
            'secret' => $secret,
            'url' => route('social.redirect', ['provider' => $provider->value, 'app' => $id]),
        ]]);
    }

    public function exchange(Request $request): JsonResponse
    {
        $data = $request->validate([
            'request_id' => ['required', 'string', 'size:40'],
            'secret' => ['required', 'string', 'size:64'],
            'code' => ['required', 'string', 'size:64'],
            'device_name' => ['required', 'string', 'max:255'],
        ]);

        $grant = Cache::pull('social-app-code:' . hash('sha256', $data['code']));
        $secretHash = Cache::pull("social-app:{$data['request_id']}");

        $isValid = is_array($grant)
            && is_string($secretHash)
            && hash_equals($grant['request'], $data['request_id'])
            && hash_equals($secretHash, hash('sha256', $data['secret']));

        $user = $isValid ? User::find($grant['user']) : null;

        if (! $user) {
            throw ValidationException::withMessages(['code' => 'That sign-in expired. Please try again.']);
        }

        return response()->json([
            'token' => $user->createToken($data['device_name'])->plainTextToken,
            'user' => UserProfileResource::make($user)->resolve($request),
        ]);
    }
}
