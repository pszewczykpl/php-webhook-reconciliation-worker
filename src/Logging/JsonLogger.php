<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Logging;

final class JsonLogger
{
    /** @var list<array<string, mixed>> */
    private array $entries = [];

    public function __construct(
        private readonly bool $emitToStdout = false,
    ) {
    }

    /**
     * @param array<string, mixed> $context
     */
    public function log(string $level, string $message, string $correlationId, array $context = []): void
    {
        $record = [
            'ts' => gmdate('c'),
            'level' => $level,
            'correlation_id' => $correlationId,
            'message' => $message,
            'context' => $context,
        ];
        $this->entries[] = $record;
        if ($this->emitToStdout) {
            fwrite(STDOUT, json_encode($record, JSON_UNESCAPED_SLASHES) . "\n");
        }
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function entries(): array
    {
        return $this->entries;
    }
}
