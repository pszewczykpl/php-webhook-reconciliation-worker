<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Enum;

enum Currency: string
{
    case PLN = 'PLN';
    case EUR = 'EUR';
    case USD = 'USD';
    case GBP = 'GBP';
}
