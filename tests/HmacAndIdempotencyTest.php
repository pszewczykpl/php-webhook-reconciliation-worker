<?php

declare(strict_types=1);

use Pszewczyk\Reconciliation\Logging\JsonLogger;
use Pszewczyk\Reconciliation\Security\HmacSignatureVerifier;
use Pszewczyk\Reconciliation\Storage\SqliteReconciliationStore;
use Pszewczyk\Reconciliation\Worker\WebhookIngestor;

function registerHmacAndIdempotencyTests(TestRunner $runner): void
{
    $runner->run('hmac verifier accepts valid signature within replay window', static function (): void {
        $verifier = new HmacSignatureVerifier('whsec_test_2022', 300);
        $payload = '{"event_id":"evt_1"}';
        $ts = 1666700000;
        $sig = $verifier->sign($ts, $payload);

        assertSameValue(true, $verifier->verify($sig, $ts, $payload, $ts + 120));
        assertSameValue(false, $verifier->verify($sig, $ts, $payload, $ts + 301), 'expired replay');
        assertSameValue(false, $verifier->verify('sha256=deadbeef', $ts, $payload, $ts), 'tampered sig');
    });

    $runner->run('idempotent webhook ingestion deduplicates repeated event_id deliveries', static function (): void {
        $store = new SqliteReconciliationStore('sqlite::memory:');
        $verifier = new HmacSignatureVerifier('whsec_test_2022', 300);
        $logger = new JsonLogger();
        $ingestor = new WebhookIngestor($verifier, $store, $logger);

        $now = 1666700100;
        $payload = json_encode([
            'event_id' => 'evt_dup_001',
            'type' => 'invoice.paid',
            'invoice_number' => 'FV/2022/10/001',
            'amount_minor' => 10000,
            'currency' => 'EUR',
            'buyer_vat_id' => 'DE123456789',
        ], JSON_THROW_ON_ERROR);
        $sig = $verifier->sign($now, $payload);

        $first = $ingestor->ingest($sig, $now, $payload, $now);
        assertSameValue(false, $first['duplicate']);

        $second = $ingestor->ingest($sig, $now, $payload, $now + 5);
        assertSameValue(true, $second['duplicate']);
        assertSameValue(1, count($store->fetchDueJobs($now + 10)));
    });
}
