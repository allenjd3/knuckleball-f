<?php

use App\Models\User;
use App\Services\EntitlementService;
use Illuminate\Testing\TestResponse;

beforeEach(function () {
    config([
        'services.revenuecat.webhook_secret' => 'rc-secret',
        'services.stripe_pro.webhook_secret' => 'whsec_test',
        'knuckleball.pro.stripe_price_ids' => ['price_pro_monthly', 'price_pro_yearly'],
    ]);
});

function revenueCatEvent(string $type, string $appUserId, ?int $expiresAtMs, array $overrides = []): array
{
    return ['api_version' => '1.0', 'event' => [
        'type' => $type,
        'app_user_id' => $appUserId,
        'expiration_at_ms' => $expiresAtMs,
        'entitlement_ids' => ['pro'],
        ...$overrides,
    ]];
}

function postSignedStripeEvent(array $event): TestResponse
{
    $payload = json_encode($event);
    $timestamp = time();
    $signature = hash_hmac('sha256', "{$timestamp}.{$payload}", 'whsec_test');

    return test()->call('POST', route('api.v1.webhooks.entitlements'), [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => "t={$timestamp},v1={$signature}",
        'CONTENT_TYPE' => 'application/json',
    ], $payload);
}

function stripeSubscriptionEvent(string $type, string $status, string $customer, string $price = 'price_pro_monthly'): array
{
    return [
        'id' => 'evt_1',
        'object' => 'event',
        'type' => $type,
        'data' => ['object' => [
            'id' => 'sub_1',
            'object' => 'subscription',
            'customer' => $customer,
            'status' => $status,
            'ended_at' => $type === 'customer.subscription.deleted' ? now()->timestamp : null,
            'items' => ['data' => [['price' => ['id' => $price], 'current_period_end' => now()->addMonth()->timestamp]]],
        ]],
    ];
}

test('revenuecat purchases grant pro until the expiration', function () {
    $user = User::factory()->create(['revenuecat_app_user_id' => 'kb_abc']);
    $expires = now()->addYear()->startOfSecond();

    $this->withHeader('Authorization', 'Bearer rc-secret')
        ->postJson(route('api.v1.webhooks.entitlements'), revenueCatEvent('INITIAL_PURCHASE', 'kb_abc', $expires->getTimestampMs()))
        ->assertSuccessful();

    expect($user->fresh()->isPro())->toBeTrue()
        ->and($user->fresh()->pro_expires_at->timestamp)->toBe($expires->timestamp)
        ->and($user->fresh()->pro_entitlement_source)->toBe('revenuecat');
});

test('revenuecat expiration ends pro access', function () {
    $user = User::factory()->create(['revenuecat_app_user_id' => 'kb_abc', 'pro_expires_at' => now()->addDay(), 'pro_entitlement_source' => 'revenuecat']);

    $this->withHeader('Authorization', 'rc-secret')
        ->postJson(route('api.v1.webhooks.entitlements'), revenueCatEvent('EXPIRATION', 'kb_abc', now()->subMinute()->getTimestampMs()))
        ->assertSuccessful();

    expect($user->fresh()->isPro())->toBeFalse();
});

test('revenuecat cancellations keep access until the period ends', function () {
    $user = User::factory()->create(['revenuecat_app_user_id' => 'kb_abc', 'pro_expires_at' => now()->addWeek(), 'pro_entitlement_source' => 'revenuecat']);

    $this->withHeader('Authorization', 'rc-secret')
        ->postJson(route('api.v1.webhooks.entitlements'), revenueCatEvent('CANCELLATION', 'kb_abc', now()->addWeek()->getTimestampMs()))
        ->assertSuccessful();

    expect($user->fresh()->isPro())->toBeTrue();
});

test('revenuecat webhooks require the shared secret', function () {
    User::factory()->create(['revenuecat_app_user_id' => 'kb_abc']);

    $this->withHeader('Authorization', 'Bearer wrong')
        ->postJson(route('api.v1.webhooks.entitlements'), revenueCatEvent('INITIAL_PURCHASE', 'kb_abc', now()->addYear()->getTimestampMs()))
        ->assertUnauthorized();

    expect(User::first()->isPro())->toBeFalse();
});

test('stripe pro subscriptions grant and revoke pro', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_123']);

    postSignedStripeEvent(stripeSubscriptionEvent('customer.subscription.created', 'active', 'cus_123'))->assertSuccessful();
    expect($user->fresh()->isPro())->toBeTrue()->and($user->fresh()->pro_entitlement_source)->toBe('stripe');

    postSignedStripeEvent(stripeSubscriptionEvent('customer.subscription.deleted', 'canceled', 'cus_123'))->assertSuccessful();
    expect($user->fresh()->isPro())->toBeFalse();
});

test('non-pro stripe subscriptions are ignored', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_123']);

    postSignedStripeEvent(stripeSubscriptionEvent('customer.subscription.created', 'active', 'cus_123', 'price_promoter'))->assertSuccessful();

    expect($user->fresh()->isPro())->toBeFalse();
});

test('a stripe cancellation does not revoke an active app store entitlement', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_123', 'pro_expires_at' => now()->addMonths(6), 'pro_entitlement_source' => 'revenuecat']);

    postSignedStripeEvent(stripeSubscriptionEvent('customer.subscription.deleted', 'canceled', 'cus_123'))->assertSuccessful();

    expect($user->fresh()->isPro())->toBeTrue();
});

test('stripe events with a bad signature are rejected', function () {
    $this->call('POST', route('api.v1.webhooks.entitlements'), [], [], [], [
        'HTTP_STRIPE_SIGNATURE' => 't=1,v1=bad', 'CONTENT_TYPE' => 'application/json',
    ], '{}')->assertBadRequest();
});

test('a cashier pro subscription grants pro immediately after checkout', function () {
    config(['knuckleball.pro.stripe_price_ids' => []]);
    $user = User::factory()->create(['stripe_id' => 'cus_456']);

    app(EntitlementService::class)->syncStripeSubscription([
        'id' => 'sub_9',
        'customer' => 'cus_456',
        'status' => 'active',
        'metadata' => ['type' => 'pro'],
        'items' => ['data' => [['price' => ['id' => 'price_unlisted'], 'current_period_end' => now()->addYear()->timestamp]]],
    ]);

    expect($user->fresh()->isPro())->toBeTrue()
        ->and($user->fresh()->pro_entitlement_source)->toBe('stripe');
});

test('the pro stripe price ids are recognised from the billing config', function () {
    config(['knuckleball.pro.stripe_price_ids' => ['price_pro_monthly_env']]);
    $user = User::factory()->create(['stripe_id' => 'cus_789']);

    postSignedStripeEvent(stripeSubscriptionEvent('customer.subscription.created', 'active', 'cus_789', 'price_pro_monthly_env'))->assertSuccessful();

    expect($user->fresh()->isPro())->toBeTrue();
});
