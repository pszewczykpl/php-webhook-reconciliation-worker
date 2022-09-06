<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Enum;

enum ReconciliationStatus: string
{
    case PENDING = 'pending';
    case RECONCILED = 'reconciled';
    case VAT_MISMATCH = 'vat_mismatch';
    case FAILED = 'failed';
}
