<?php

namespace App\Enums;

enum EntitlementSource: string
{
    case Stripe = 'stripe';
    case RevenueCat = 'revenuecat';
}
