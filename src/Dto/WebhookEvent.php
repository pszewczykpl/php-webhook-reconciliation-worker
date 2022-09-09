<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Dto;

use Pszewczyk\Reconciliation\Enum\Currency;
use Pszewczyk\Reconciliation\Enum\WebhookEventType;

final class WebhookEvent
{
    public function __construct(
        public readonly string $eventId,
        public readonly WebhookEventType $type,
        public readonly string $invoiceNumber,
        public readonly int $amountMinor,
        public readonly Currency $currency,
        public readonly ?string $buyerVatId,
        public readonly string $occurredAt,
    ) {
    }
}
