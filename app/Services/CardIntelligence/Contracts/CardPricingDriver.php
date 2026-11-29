<?php

namespace App\Services\CardIntelligence\Contracts;

use App\Services\CardIntelligence\Data\CardPriceQuote;
use App\Services\CardIntelligence\Data\RecognizedCard;

interface CardPricingDriver
{
    public function name(): string;

    public function isConfigured(): bool;

    public function quote(RecognizedCard $card): ?CardPriceQuote;
}
