<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Dto;

use Pszewczyk\Reconciliation\Enum\JobState;

final class SyncJob
{
    public function __construct(
        public readonly int $id,
        public readonly string $eventId,
        public readonly string $payloadJson,
        public readonly JobState $state,
        public readonly int $attempts,
        public readonly int $maxAttempts,
        public readonly int $nextRunAt,
    ) {
    }
}
