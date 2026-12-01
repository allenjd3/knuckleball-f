<?php

use App\Livewire\BillingSettings;
use App\Models\User;
use Livewire\Livewire;

test('guests cannot access billing settings', function () {
    Livewire::test(BillingSettings::class)
        ->assertStatus(401);
});

test('authenticated users can access billing settings', function () {
    $user = User::factory()->create();

    Livewire::actingAs($user)
        ->test(BillingSettings::class)
        ->assertStatus(200);
});

function proSubscriptionFor(User $user, array $attributes = []): void
{
    $user->subscriptions()->create([
        'type' => 'pro',
        'stripe_id' => 'sub_' . $user->id,
        'stripe_status' => 'active',
        'stripe_price' => 'price_pro_monthly',
        'quantity' => 1,
        ...$attributes,
    ]);
}

test('free members see the knuckleball pro plans', function () {
    Livewire::actingAs(User::factory()->create())
        ->test(BillingSettings::class)
        ->assertSee('Knuckleball Pro')
        ->assertSee('$4.99')
        ->assertSee('$39.99')
        ->assertSee('Unlimited card scans (free members get 50 a month)');
});

test('pro checkout reports when the stripe prices are not configured', function () {
    config(['stripe_products.prices.pro_monthly' => null]);

    Livewire::actingAs(User::factory()->create())
        ->test(BillingSettings::class)
        ->set('proPlan', 'monthly')
        ->call('confirmProSubscription', 'pm_card_visa')
        ->assertSet('proError', 'Knuckleball Pro is not yet configured. Please contact support.')
        ->assertSet('proCheckoutSuccess', false);
});

test('members with an active pro subscription cannot subscribe twice', function () {
    config(['stripe_products.prices.pro_yearly' => 'price_pro_yearly']);
    $user = User::factory()->create(['stripe_id' => 'cus_123', 'pro_expires_at' => now()->addMonth()]);
    proSubscriptionFor($user);

    Livewire::actingAs($user)
        ->test(BillingSettings::class)
        ->call('confirmProSubscription', 'pm_card_visa')
        ->assertSet('proError', 'You already have Knuckleball Pro.');

    expect($user->subscriptions()->count())->toBe(1);
});

test('active pro subscribers see their renewal date and can cancel', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_123', 'pro_expires_at' => now()->addMonth()->startOfDay()]);
    proSubscriptionFor($user);

    Livewire::actingAs($user)
        ->test(BillingSettings::class)
        ->assertSee('Active')
        ->assertSee('Renews ' . $user->pro_expires_at->format('M j, Y'))
        ->assertSee('Cancel subscription')
        ->assertDontSee('$4.99');
});

test('cancelled pro subscriptions show when access ends and offer resume', function () {
    $user = User::factory()->create(['stripe_id' => 'cus_123', 'pro_expires_at' => now()->addDays(10)]);
    proSubscriptionFor($user, ['ends_at' => now()->addDays(10)]);

    Livewire::actingAs($user)
        ->test(BillingSettings::class)
        ->assertSee('cancelled but stays active until ' . now()->addDays(10)->format('M j, Y'))
        ->assertSee('Resume Knuckleball Pro');
});

test('members with app store pro are pointed to their phone instead of a second checkout', function () {
    $user = User::factory()->create(['pro_expires_at' => now()->addYear(), 'pro_entitlement_source' => 'revenuecat']);

    Livewire::actingAs($user)
        ->test(BillingSettings::class)
        ->assertSee('through the App Store / Google Play')
        ->assertDontSee('$4.99')
        ->call('openProCheckout', 'monthly')
        ->assertSet('proCheckoutOpen', false);
});
