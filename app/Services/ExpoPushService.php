<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Sends notifications through Expo's push service in batches of 100.
 */
class ExpoPushService
{
    private const int BATCH_SIZE = 100;

    public static function isExpoToken(?string $token): bool
    {
        return is_string($token) && (bool) preg_match('/^(ExponentPushToken|ExpoPushToken)\[[^\]]+\]$/', $token);
    }

    /**
     * @param  array<int, string>  $tokens
     * @param  array<string, mixed>  $data
     */
    public function send(array $tokens, string $title, string $body, array $data = []): void
    {
        $tokens = array_values(array_unique(array_filter($tokens, fn ($token) => self::isExpoToken($token))));

        foreach (array_chunk($tokens, self::BATCH_SIZE) as $batch) {
            $messages = array_map(fn (string $token) => [
                'to' => $token,
                'title' => $title,
                'body' => $body,
                'data' => $data,
                'sound' => 'default',
            ], $batch);

            try {
                Http::acceptJson()
                    ->when(config('services.expo.access_token'), fn ($request, $token) => $request->withToken($token))
                    ->timeout(10)
                    ->post(config('services.expo.push_url'), $messages)
                    ->throw();
            } catch (Throwable $exception) {
                Log::warning('Expo push send failed', ['error' => $exception->getMessage(), 'count' => count($batch)]);
            }
        }
    }
}
