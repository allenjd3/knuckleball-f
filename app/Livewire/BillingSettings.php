<?php

namespace App\Livewire;

use App\Enums\EntitlementSource;
use App\Models\FeaturedListing;
use App\Models\FeaturedShop;
use App\Services\EntitlementService;
use Exception;
use Laravel\Cashier\Exceptions\IncompletePayment;
use Laravel\Cashier\Subscription;
use Livewire\Attributes\Computed;
use Livewire\Component;

class BillingSettings extends Component
{
    public const string PRO_SUBSCRIPTION = 'pro';

    public bool $proCheckoutOpen = false;
    public bool $proCheckoutSuccess = false;
    public string $proPlan = 'yearly';
    public string $proError = '';

    public bool $promoterCheckoutOpen = false;
    public bool $promoterCheckoutSuccess = false;
    public string $promoterPlan = 'monthly';
    public string $promoterError = '';

    public bool $shopCheckoutOpen = false;
    public bool $shopCheckoutSuccess = false;
    public string $shopPlan = 'monthly';
    public string $shopError = '';

    public string $confirmCancel = ''; // 'pro' | 'promoter' | 'shop'

    public function mount(): void
    {
        abort_unless(auth()->check(), 401);
    }

    #[Computed]
    public function featuredListings()
    {
        return FeaturedListing::with('event')
            ->where('user_id', auth()->id())
            ->latest()
            ->get();
    }

    #[Computed]
    public function featuredShops()
    {
        return FeaturedShop::with('cardShop')
            ->where('user_id', auth()->id())
            ->latest()
            ->get();
    }

    #[Computed]
    public function proSubscription(): ?Subscription
    {
        return auth()->user()->subscription(self::PRO_SUBSCRIPTION);
    }

    /**
     * Pro bought through the App Store / Play Store rather than Stripe.
     */
    #[Computed]
    public function hasAppStorePro(): bool
    {
        $user = auth()->user();

        return $user->isPro() && $user->pro_entitlement_source === EntitlementSource::RevenueCat->value;
    }

    #[Computed]
    public function promoterSubscription()
    {
        return auth()->user()->subscription('promoter');
    }

    #[Computed]
    public function shopSubscription()
    {
        return auth()->user()->subscription('shop_featured');
    }

    // ── Knuckleball Pro ─────────────────────────────────────────────────────

    public function openProCheckout(string $plan = 'yearly'): void
    {
        if ($this->hasAppStorePro) {
            return;
        }

        $this->proPlan = in_array($plan, ['monthly', 'yearly'], true) ? $plan : 'yearly';
        $this->proError = '';
        $this->proCheckoutSuccess = false;
        $this->proCheckoutOpen = true;
        $this->createIntent('stripe-pro-intent-ready');
    }

    public function confirmProSubscription(string $paymentMethodId): void
    {
        $this->proError = '';

        try {
            $user = auth()->user();
            $priceId = config("stripe_products.prices.pro_{$this->proPlan}");

            if (! $priceId) {
                $this->proError = 'Knuckleball Pro is not yet configured. Please contact support.';

                return;
            }

            if ($user->subscribed(self::PRO_SUBSCRIPTION)) {
                $this->proError = 'You already have Knuckleball Pro.';

                return;
            }

            $user->updateDefaultPaymentMethod($paymentMethodId);
            $subscription = $user->newSubscription(self::PRO_SUBSCRIPTION, $priceId)->create($paymentMethodId);

            $this->activatePro($subscription);
        } catch (IncompletePayment $e) {
            $this->dispatch('stripe-pro-payment-action-required', clientSecret: $e->payment->clientSecret());
        } catch (Exception $e) {
            $this->proError = $e->getMessage();
        }
    }

    public function finalizeProSubscription(): void
    {
        $subscription = auth()->user()->subscription(self::PRO_SUBSCRIPTION);

        if ($subscription) {
            $this->activatePro($subscription);
        }
    }

    public function cancelPro(): void
    {
        try {
            $this->proSubscription?->cancel();
            $this->confirmCancel = '';
            unset($this->proSubscription);
            $this->dispatch('notify', message: 'Knuckleball Pro cancelled. Your Pro features continue until the end of the billing period.');
        } catch (Exception $e) {
            $this->dispatch('notify', message: 'Could not cancel: ' . $e->getMessage());
        }
    }

    public function resumePro(): void
    {
        try {
            if ($this->proSubscription?->onGracePeriod()) {
                $this->proSubscription->resume();
            }
            unset($this->proSubscription);
            $this->dispatch('notify', message: 'Knuckleball Pro resumed.');
        } catch (Exception $e) {
            $this->dispatch('notify', message: 'Could not resume: ' . $e->getMessage());
        }
    }

    // ── Promoter Pass ───────────────────────────────────────────────────────

    public function openPromoterCheckout(string $plan = 'monthly'): void
    {
        $this->promoterPlan = $plan;
        $this->promoterError = '';
        $this->promoterCheckoutSuccess = false;
        $this->promoterCheckoutOpen = true;
        $this->createPromoterIntent();
    }

    public function selectPromoterPlan(string $plan): void
    {
        $this->promoterPlan = $plan;
    }

    public function confirmPromoterSubscription(string $paymentMethodId): void
    {
        $this->promoterError = '';

        try {
            $user = auth()->user();
            $priceId = config("stripe_products.prices.promoter_{$this->promoterPlan}");

            if (! $priceId) {
                $this->promoterError = 'Promoter Pass is not yet configured. Please contact support.';

                return;
            }

            $user->updateDefaultPaymentMethod($paymentMethodId);
            $user->newSubscription('promoter', $priceId)->create($paymentMethodId);
            $user->events()->where('status', 'approved')->update(['is_featured' => true]);

            $this->promoterCheckoutSuccess = true;
            $this->promoterCheckoutOpen = false;
            unset($this->promoterSubscription);
        } catch (IncompletePayment $e) {
            $this->dispatch('stripe-promoter-payment-action-required', clientSecret: $e->payment->clientSecret());
        } catch (Exception $e) {
            $this->promoterError = $e->getMessage();
        }
    }

    public function cancelPromoter(): void
    {
        try {
            auth()->user()->subscription('promoter')?->cancel();
            $this->confirmCancel = '';
            unset($this->promoterSubscription);
            $this->dispatch('notify', message: 'Promoter Pass cancelled. Access continues until the end of the billing period.');
        } catch (Exception $e) {
            $this->dispatch('notify', message: 'Could not cancel: ' . $e->getMessage());
        }
    }

    // ── Featured Shop ────────────────────────────────────────────────────────

    public function openShopCheckout(string $plan = 'monthly'): void
    {
        $this->shopPlan = $plan;
        $this->shopError = '';
        $this->shopCheckoutSuccess = false;
        $this->shopCheckoutOpen = true;
        $this->createShopIntent();
    }

    public function selectShopPlan(string $plan): void
    {
        $this->shopPlan = $plan;
    }

    public function cancelShopSubscription(): void
    {
        try {
            auth()->user()->subscription('shop_featured')?->cancel();
            $this->confirmCancel = '';
            unset($this->shopSubscription);
            $this->dispatch('notify', message: 'Shop subscription cancelled. Featured status continues until the end of the billing period.');
        } catch (Exception $e) {
            $this->dispatch('notify', message: 'Could not cancel: ' . $e->getMessage());
        }
    }

    public function render()
    {
        return view('livewire.billing-settings')->layout('layouts.app');
    }

    public function finalizePromoterSubscription(): void
    {
        $user = auth()->user();
        $user->events()->where('status', 'approved')->update(['is_featured' => true]);
        $this->promoterCheckoutSuccess = true;
        $this->promoterCheckoutOpen = false;
        unset($this->promoterSubscription);
    }

    /**
     * Grant Pro as soon as Stripe confirms, rather than waiting for the webhook.
     */
    private function activatePro(Subscription $subscription): void
    {
        app(EntitlementService::class)->syncStripeSubscription($subscription->asStripeSubscription()->toArray());

        $this->proCheckoutSuccess = true;
        $this->proCheckoutOpen = false;
        unset($this->proSubscription, $this->hasAppStorePro);
    }

    private function createPromoterIntent(): void
    {
        $user = auth()->user();
        $user->createOrGetStripeCustomer();
        $intent = $user->createSetupIntent(['usage' => 'off_session']);
        $this->dispatch('stripe-promoter-intent-ready', clientSecret: $intent->client_secret);
    }

    private function createIntent(string $event): void
    {
        $user = auth()->user();
        $user->createOrGetStripeCustomer();
        $intent = $user->createSetupIntent(['usage' => 'off_session']);
        $this->dispatch($event, clientSecret: $intent->client_secret);
    }

    private function createShopIntent(): void
    {
        $user = auth()->user();
        $user->createOrGetStripeCustomer();
        $intent = $user->createSetupIntent(['usage' => 'off_session']);
        $this->dispatch('stripe-shop-billing-intent-ready', clientSecret: $intent->client_secret);
    }
}
