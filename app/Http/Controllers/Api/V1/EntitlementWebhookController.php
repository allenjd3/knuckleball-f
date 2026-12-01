<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Services\EntitlementService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use UnexpectedValueException;

/**
 * Single endpoint for Pro entitlement events from Stripe (signed with
 * `Stripe-Signature`) and RevenueCat (shared secret in `Authorization`).
 */
class EntitlementWebhookController extends Controller
{
    public function __invoke(Request $request, EntitlementService $entitlements): JsonResponse
    {
        if ($signature = $request->header('Stripe-Signature')) {
            try {
                $event = Webhook::constructEvent(
                    $request->getContent(),
                    $signature,
                    (string) config('services.stripe_pro.webhook_secret'),
                );
            } catch (SignatureVerificationException|UnexpectedValueException) {
                return response()->json(['message' => 'Invalid Stripe signature.'], 400);
            }

            $entitlements->handleStripeEvent($event->toArray());

            return response()->json(['received' => true, 'source' => 'stripe']);
        }

        $secret = (string) config('services.revenuecat.webhook_secret');
        $authorization = (string) $request->header('Authorization');

        if ($secret === '' || ! (hash_equals($secret, $authorization) || hash_equals('Bearer ' . $secret, $authorization))) {
            return response()->json(['message' => 'Unauthorized.'], 401);
        }

        $entitlements->handleRevenueCatEvent($request->json()->all());

        return response()->json(['received' => true, 'source' => 'revenuecat']);
    }
}
