<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Dto;

use Pszewczyk\Reconciliation\Enum\Currency;
use Pszewczyk\Reconciliation\Enum\ReconciliationStatus;

final class InvoiceRecord
{
    public function __construct(
        public readonly string $invoiceNumber,
        public readonly int $amountMinor,
        public readonly Currency $currency,
        public readonly ?int $settledPlnMinor,
        public readonly ?float $fxRate,
        public readonly ?bool $vatValid,
        public readonly ReconciliationStatus $status,
    ) {
    }
}
