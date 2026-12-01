<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\V1\LoginRequest;
use App\Http\Requests\Api\V1\PushTokenRequest;
use App\Http\Requests\Api\V1\RegisterRequest;
use App\Http\Resources\V1\UserProfileResource;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Contracts\TwoFactorAuthenticationProvider;

class AuthController extends Controller
{
    public function login(LoginRequest $request, TwoFactorAuthenticationProvider $twoFactor): JsonResponse
    {
        $user = User::where('email', $request->string('email'))->first();

        if (! $user || ! Hash::check($request->string('password'), $user->password)) {
            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        if ($user->two_factor_secret && $user->two_factor_confirmed_at) {
            $code = (string) $request->input('two_factor_code');

            if ($code === '') {
                return response()->json(['message' => 'Two-factor code required.', 'two_factor_required' => true], 422);
            }

            if (! $twoFactor->verify(decrypt($user->two_factor_secret), $code)) {
                throw ValidationException::withMessages(['two_factor_code' => 'That two-factor code is invalid.']);
            }
        }

        return response()->json([
            'token' => $user->createToken($request->string('device_name'))->plainTextToken,
            'user' => UserProfileResource::make($user)->resolve($request),
        ]);
    }

    public function register(RegisterRequest $request): JsonResponse
    {
        $user = User::create([
            'name' => $request->string('name')->trim()->toString(),
            'email' => $request->string('email')->trim()->toString(),
            'password' => Hash::make($request->string('password')),
            'published_at' => now(),
        ]);

        event(new Registered($user));

        return response()->json([
            'token' => $user->createToken($request->string('device_name'))->plainTextToken,
            'user' => UserProfileResource::make($user)->resolve($request),
        ], 201);
    }

    public function logout(Request $request): Response
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->noContent();
    }

    public function me(Request $request): UserProfileResource
    {
        return UserProfileResource::make($request->user());
    }

    public function pushToken(PushTokenRequest $request): JsonResponse
    {
        $request->user()->forceFill(['expo_push_token' => $request->input('expo_push_token')])->save();

        return response()->json(['registered' => filled($request->input('expo_push_token'))]);
    }
}
