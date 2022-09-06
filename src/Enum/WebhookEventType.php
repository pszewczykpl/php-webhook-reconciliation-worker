<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Enum;

enum WebhookEventType: string
{
    case INVOICE_PAID = 'invoice.paid';
    case INVOICE_REFUNDED = 'invoice.refunded';
    case PAYMENT_SETTLED = 'payment.settled';
}
