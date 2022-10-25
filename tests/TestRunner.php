<?php

declare(strict_types=1);

final class TestRunner
{
    private int $passed = 0;

    public function run(string $name, callable $fn): void
    {
        $fn();
        $this->passed++;
        fwrite(STDOUT, "[PASS] {$name}\n");
    }

    public function summary(): void
    {
        fwrite(STDOUT, "Total passed: {$this->passed}\n");
    }
}

function assertSameValue(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(
            ($msg !== '' ? $msg . ': ' : '') .
            'Expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)
        );
    }
}

function assertThrows(string $exceptionClass, callable $fn): void
{
    try {
        $fn();
    } catch (Throwable $e) {
        if ($e instanceof $exceptionClass) {
            return;
        }
        throw new RuntimeException('Expected ' . $exceptionClass . ', got ' . $e::class . ': ' . $e->getMessage());
    }
    throw new RuntimeException('Expected exception ' . $exceptionClass . ' was not thrown');
}
