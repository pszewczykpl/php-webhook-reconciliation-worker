<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Dto;

use Pszewczyk\Reconciliation\Enum\Currency;

final class ExchangeRateQuote
{
    public function __construct(
        public readonly Currency $currency,
        public readonly float $midRate,
        public readonly string $tableNumber,
        public readonly string $effectiveDate,
    ) {
    }
}
