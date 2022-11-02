<?php

declare(strict_types=1);

use Pszewczyk\Reconciliation\Client\NbpExchangeRateClient;
use Pszewczyk\Reconciliation\Client\ViesVatClient;
use Pszewczyk\Reconciliation\Enum\ReconciliationStatus;
use Pszewczyk\Reconciliation\Http\HttpResponse;
use Pszewczyk\Reconciliation\Http\MockHttpTransport;
use Pszewczyk\Reconciliation\Logging\JsonLogger;
use Pszewczyk\Reconciliation\Security\HmacSignatureVerifier;
use Pszewczyk\Reconciliation\Storage\SqliteReconciliationStore;
use Pszewczyk\Reconciliation\Worker\ReconciliationWorker;
use Pszewczyk\Reconciliation\Worker\WebhookIngestor;

function registerReconciliationIntegrationTests(TestRunner $runner): void
{
    $runner->run('reconciles EUR invoice via NBP FX conversion and EU VIES VAT validation', static function (): void {
        $store = new SqliteReconciliationStore('sqlite::memory:');
        $verifier = new HmacSignatureVerifier('whsec_live_mock');
        $logger = new JsonLogger();
        $ingestor = new WebhookIngestor($verifier, $store, $logger);

        $mockHttp = new MockHttpTransport();
        $mockHttp->enqueue('/exchangerates/rates/a/EUR/', new HttpResponse(200, json_encode([
            'table' => 'A',
            'code' => 'EUR',
            'rates' => [['no' => '212/A/NBP/2022', 'effectiveDate' => '2022-11-02', 'mid' => 4.715]],
        ], JSON_THROW_ON_ERROR)));
        $mockHttp->enqueue('/ms/DE/vat/123456789', new HttpResponse(200, json_encode([
            'isValid' => true,
            'name' => 'ACME GmbH',
        ], JSON_THROW_ON_ERROR)));

        $now = 1667410000;
        $payload = json_encode([
            'event_id' => 'evt_eur_100',
            'type' => 'invoice.paid',
            'invoice_number' => 'FV/2022/11/100',
            'amount_minor' => 20000,
            'currency' => 'EUR',
            'buyer_vat_id' => 'DE123456789',
        ], JSON_THROW_ON_ERROR);

        $ingestor->ingest($verifier->sign($now, $payload), $now, $payload, $now);

        $worker = new ReconciliationWorker(
            store: $store,
            nbpClient: new NbpExchangeRateClient($mockHttp),
            viesClient: new ViesVatClient($mockHttp),
            logger: $logger,
        );
        assertSameValue(1, $worker->runBatch($now));

        $inv = $store->findInvoice('FV/2022/11/100');
        assertSameValue(ReconciliationStatus::RECONCILED, $inv?->status);
        assertSameValue(94300, $inv?->settledPlnMinor);
        assertSameValue(true, $inv?->vatValid);
    });

    $runner->run('retries transient 503 failure with exponential backoff and recovers', static function (): void {
        $store = new SqliteReconciliationStore('sqlite::memory:');
        $verifier = new HmacSignatureVerifier('whsec_retry');
        $logger = new JsonLogger();
        $ingestor = new WebhookIngestor($verifier, $store, $logger);

        $mockHttp = new MockHttpTransport();
        $mockHttp->enqueue('/exchangerates/rates/a/USD/', new HttpResponse(503, 'Service Unavailable'));
        $mockHttp->enqueue('/exchangerates/rates/a/USD/', new HttpResponse(200, json_encode([
            'table' => 'A',
            'code' => 'USD',
            'rates' => [['no' => '212/A/NBP/2022', 'effectiveDate' => '2022-11-02', 'mid' => 4.75]],
        ], JSON_THROW_ON_ERROR)));

        $now = 1667411000;
        $payload = json_encode([
            'event_id' => 'evt_usd_retry',
            'type' => 'payment.settled',
            'invoice_number' => 'FV/2022/11/101',
            'amount_minor' => 10000,
            'currency' => 'USD',
        ], JSON_THROW_ON_ERROR);

        $ingestor->ingest($verifier->sign($now, $payload), $now, $payload, $now);

        $worker = new ReconciliationWorker(
            store: $store,
            nbpClient: new NbpExchangeRateClient($mockHttp),
            viesClient: new ViesVatClient($mockHttp),
            logger: $logger,
            baseBackoffSeconds: 10,
        );

        assertSameValue(1, $worker->runBatch($now));
        assertSameValue(0, $worker->runBatch($now + 5), 'not due yet before backoff');
        assertSameValue(1, $worker->runBatch($now + 10), 'due after 10s backoff');

        $inv = $store->findInvoice('FV/2022/11/101');
        assertSameValue(ReconciliationStatus::RECONCILED, $inv?->status);
        assertSameValue(47500, $inv?->settledPlnMinor);
        assertSameValue(0, count($store->listDeadLetters()));
    });

    $runner->run('routes permanent 400 failure directly to dead-letter queue', static function (): void {
        $store = new SqliteReconciliationStore('sqlite::memory:');
        $verifier = new HmacSignatureVerifier('whsec_dlq');
        $logger = new JsonLogger();
        $ingestor = new WebhookIngestor($verifier, $store, $logger);

        $mockHttp = new MockHttpTransport();
        $mockHttp->enqueue('/exchangerates/rates/a/GBP/', new HttpResponse(400, 'Bad Request'));

        $now = 1667412000;
        $payload = json_encode([
            'event_id' => 'evt_gbp_dlq',
            'type' => 'invoice.paid',
            'invoice_number' => 'FV/2022/11/102',
            'amount_minor' => 5000,
            'currency' => 'GBP',
        ], JSON_THROW_ON_ERROR);

        $ingestor->ingest($verifier->sign($now, $payload), $now, $payload, $now);

        $worker = new ReconciliationWorker(
            store: $store,
            nbpClient: new NbpExchangeRateClient($mockHttp),
            viesClient: new ViesVatClient($mockHttp),
            logger: $logger,
        );

        assertSameValue(1, $worker->runBatch($now));
        $dlq = $store->listDeadLetters();
        assertSameValue(1, count($dlq));
        assertSameValue('evt_gbp_dlq', $dlq[0]['event_id']);
    });
}
