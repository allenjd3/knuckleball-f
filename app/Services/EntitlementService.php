<?php

namespace App\Services;

use App\Enums\EntitlementSource;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

/**
 * Keeps `users.pro_expires_at` in sync from both billing systems: Stripe
 * (web subscriptions) and RevenueCat (App Store / Play Store purchases).
 */
class EntitlementService
{
    private const array STRIPE_ACTIVE_STATUSES = ['active', 'trialing', 'past_due'];

    private const array REVENUECAT_GRANT_EVENTS = [
        'INITIAL_PURCHASE',
        'RENEWAL',
        'PRODUCT_CHANGE',
        'UNCANCELLATION',
        'NON_RENEWING_PURCHASE',
        'SUBSCRIPTION_EXTENDED',
        'TEMPORARY_ENTITLEMENT_GRANT',
    ];

    /**
     * @param  array<string, mixed>  $event  a Stripe webhook event
     */
    public function handleStripeEvent(array $event): ?User
    {
        $type = (string) data_get($event, 'type');

        if (! str_starts_with($type, 'customer.subscription.')) {
            return null;
        }

        $subscription = (array) data_get($event, 'data.object', []);

        if (! $this->isProSubscription($subscription)) {
            return null;
        }

        $user = User::where('stripe_id', data_get($subscription, 'customer'))->first();

        if (! $user) {
            return null;
        }

        $status = (string) data_get($subscription, 'status');

        if ($type !== 'customer.subscription.deleted' && in_array($status, self::STRIPE_ACTIVE_STATUSES, true)) {
            $periodEnd = data_get($subscription, 'current_period_end')
                ?? data_get($subscription, 'items.data.0.current_period_end');

            if ($periodEnd) {
                $user->grantProUntil(Carbon::createFromTimestamp((int) $periodEnd), EntitlementSource::Stripe);
            }

            return $user;
        }

        $endedAt = data_get($subscription, 'ended_at');
        $user->revokePro(EntitlementSource::Stripe, $endedAt ? Carbon::createFromTimestamp((int) $endedAt) : now());

        return $user;
    }

    /**
     * Apply a Stripe subscription object straight away, e.g. right after
     * checkout, without waiting for the webhook to arrive.
     *
     * @param  array<string, mixed>  $subscription
     */
    public function syncStripeSubscription(array $subscription): ?User
    {
        return $this->handleStripeEvent([
            'type' => 'customer.subscription.updated',
            'data' => ['object' => $subscription],
        ]);
    }

    /**
     * @param  array<string, mixed>  $payload  a RevenueCat webhook body (`{api_version, event}`)
     */
    public function handleRevenueCatEvent(array $payload): ?User
    {
        $event = (array) data_get($payload, 'event', []);
        $type = (string) data_get($event, 'type');

        $entitlementIds = (array) (data_get($event, 'entitlement_ids') ?? []);
        $proEntitlement = config('knuckleball.pro.revenuecat_entitlement');

        if ($entitlementIds !== [] && ! in_array($proEntitlement, $entitlementIds, true)) {
            return null;
        }

        $user = $this->findRevenueCatUser($event);

        if (! $user) {
            Log::info('RevenueCat event for unknown app user', ['type' => $type, 'app_user_id' => data_get($event, 'app_user_id')]);

            return null;
        }

        $expiresAtMs = data_get($event, 'expiration_at_ms');
        $expiresAt = $expiresAtMs ? Carbon::createFromTimestampMs((int) $expiresAtMs) : null;

        if (in_array($type, self::REVENUECAT_GRANT_EVENTS, true)) {
            $user->grantProUntil($expiresAt ?? now()->addYears(100), EntitlementSource::RevenueCat);
        } elseif ($type === 'EXPIRATION') {
            $user->revokePro(EntitlementSource::RevenueCat, $expiresAt && $expiresAt->isPast() ? $expiresAt : now());
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $subscription
     */
    private function isProSubscription(array $subscription): bool
    {
        if (in_array(data_get($subscription, 'metadata.name') ?? data_get($subscription, 'metadata.type'), ['pro', 'knuckleball_pro'], true)) {
            return true;
        }

        $priceIds = collect(data_get($subscription, 'items.data', []))
            ->map(fn ($item) => data_get($item, 'price.id') ?? data_get($item, 'plan.id'))
            ->filter()
            ->all();

        return array_intersect($priceIds, (array) config('knuckleball.pro.stripe_price_ids')) !== [];
    }

    /**
     * @param  array<string, mixed>  $event
     */
    private function findRevenueCatUser(array $event): ?User
    {
        $ids = array_values(array_unique(array_filter([
            data_get($event, 'app_user_id'),
            data_get($event, 'original_app_user_id'),
            ...Arr::wrap(data_get($event, 'aliases', [])),
        ])));

        if ($ids === []) {
            return null;
        }

        return User::whereIn('revenuecat_app_user_id', $ids)->first();
    }
}
