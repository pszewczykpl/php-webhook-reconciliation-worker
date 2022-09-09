<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Dto;

final class VatValidationResult
{
    public function __construct(
        public readonly string $countryCode,
        public readonly string $vatNumber,
        public readonly bool $valid,
        public readonly ?string $traderName,
    ) {
    }
}
