<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Worker;

use Pszewczyk\Reconciliation\Client\NbpExchangeRateClient;
use Pszewczyk\Reconciliation\Client\ViesVatClient;
use Pszewczyk\Reconciliation\Dto\SyncJob;
use Pszewczyk\Reconciliation\Enum\Currency;
use Pszewczyk\Reconciliation\Enum\ReconciliationStatus;
use Pszewczyk\Reconciliation\Http\HttpException;
use Pszewczyk\Reconciliation\Logging\JsonLogger;
use Pszewczyk\Reconciliation\Storage\SqliteReconciliationStore;

final class ReconciliationWorker
{
    public function __construct(
        private readonly SqliteReconciliationStore $store,
        private readonly NbpExchangeRateClient $nbpClient,
        private readonly ViesVatClient $viesClient,
        private readonly JsonLogger $logger,
        private readonly int $baseBackoffSeconds = 10,
    ) {
    }

    public function runBatch(?int $now = null, int $limit = 10): int
    {
        $ts = $now ?? time();
        $jobs = $this->store->fetchDueJobs($ts, $limit);
        $handler = $this->processJob(...);
        foreach ($jobs as $job) {
            $handler($job, $ts);
        }
        return count($jobs);
    }

    private function processJob(SyncJob $job, int $now): void
    {
        try {
            $payload = json_decode($job->payloadJson, true, 512, JSON_THROW_ON_ERROR);
            $currency = Currency::from(strtoupper((string) $payload['currency']));
            $amountMinor = (int) $payload['amount_minor'];
            $invoiceNumber = (string) $payload['invoice_number'];
            $buyerVatId = isset($payload['buyer_vat_id']) && is_string($payload['buyer_vat_id'])
                ? $payload['buyer_vat_id']
                : null;

            $quote = $this->nbpClient->fetchMidRate($currency);
            $settledPlnMinor = (int) round($amountMinor * $quote->midRate);

            $vatValid = null;
            if ($buyerVatId !== null && $buyerVatId !== '') {
                $vatRes = $this->viesClient->validate($buyerVatId);
                $vatValid = $vatRes->valid;
            }

            $status = match ($vatValid) {
                false => ReconciliationStatus::VAT_MISMATCH,
                default => ReconciliationStatus::RECONCILED,
            };

            $this->store->markInvoiceReconciled(
                invoiceNumber: $invoiceNumber,
                settledPlnMinor: $settledPlnMinor,
                fxRate: $quote->midRate,
                vatValid: $vatValid,
                status: $status,
                now: $now,
            );
            $this->store->markJobCompleted($job->id);

            $this->logger->log('info', 'invoice_reconciled', $job->eventId, [
                'invoice_number' => $invoiceNumber,
                'settled_pln_minor' => $settledPlnMinor,
                'fx_rate' => $quote->midRate,
                'status' => $status->value,
            ]);
        } catch (HttpException $e) {
            $nextAttempt = $job->attempts + 1;
            if ($e->transient && $nextAttempt < $job->maxAttempts) {
                $delay = min(3600, $this->baseBackoffSeconds * (2 ** $job->attempts));
                $this->store->scheduleRetry($job->id, $now + $delay, $e->getMessage());
                $this->logger->log('warning', 'job_retry_scheduled', $job->eventId, [
                    'attempt' => $nextAttempt,
                    'delay_seconds' => $delay,
                    'error' => $e->getMessage(),
                ]);
                return;
            }

            $this->store->moveToDeadLetter($job, $e->getMessage(), $now);
            $this->logger->log('error', 'job_moved_to_dlq', $job->eventId, [
                'attempt' => $nextAttempt,
                'error' => $e->getMessage(),
            ]);
        } catch (\Throwable $e) {
            $this->store->moveToDeadLetter($job, $e->getMessage(), $now);
            $this->logger->log('error', 'job_moved_to_dlq', $job->eventId, [
                'error' => $e->getMessage(),
            ]);
        }
    }
}
