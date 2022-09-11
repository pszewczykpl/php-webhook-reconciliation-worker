<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Security;

final class HmacSignatureVerifier
{
    public function __construct(
        private readonly string $secret,
        private readonly int $toleranceSeconds = 300,
    ) {
    }

    public function sign(int $timestamp, string $payload): string
    {
        $mac = hash_hmac('sha256', $timestamp . '.' . $payload, $this->secret);
        return 'sha256=' . $mac;
    }

    public function verify(string $signatureHeader, int $timestamp, string $payload, ?int $now = null): bool
    {
        $current = $now ?? time();
        if (abs($current - $timestamp) > $this->toleranceSeconds) {
            return false;
        }
        $expected = $this->sign($timestamp, $payload);
        return hash_equals($expected, $signatureHeader);
    }
}
