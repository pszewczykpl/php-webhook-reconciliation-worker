<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Enum;

enum JobState: string
{
    case QUEUED = 'queued';
    case COMPLETED = 'completed';
    case DEAD_LETTER = 'dead_letter';
}
