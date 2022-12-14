<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Worker;

use InvalidArgumentException;
use Pszewczyk\Reconciliation\Dto\WebhookEvent;
use Pszewczyk\Reconciliation\Enum\Currency;
use Pszewczyk\Reconciliation\Enum\WebhookEventType;
use Pszewczyk\Reconciliation\Logging\JsonLogger;
use Pszewczyk\Reconciliation\Security\HmacSignatureVerifier;
use Pszewczyk\Reconciliation\Storage\SqliteReconciliationStore;

final class WebhookIngestor
{
    public function __construct(
        private readonly HmacSignatureVerifier $verifier,
        private readonly SqliteReconciliationStore $store,
        private readonly JsonLogger $logger,
    ) {
    }

    /**
     * @return array{accepted: bool, duplicate: bool, event_id: string}
     */
    public function ingest(string $signatureHeader, int $timestamp, string $rawPayload, ?int $now = null): array
    {
        $ts = $now ?? time();
        if (!$this->verifier->verify($signatureHeader, $timestamp, $rawPayload, $ts)) {
            throw new InvalidArgumentException('Invalid or expired HMAC webhook signature');
        }

        $data = json_decode($rawPayload, true);
        if (!is_array($data)) {
            throw new InvalidArgumentException('Webhook payload is not valid JSON');
        }

        $event = new WebhookEvent(
            eventId: (string) ($data['event_id'] ?? ''),
            type: WebhookEventType::from((string) ($data['type'] ?? '')),
            invoiceNumber: (string) ($data['invoice_number'] ?? ''),
            amountMinor: (int) ($data['amount_minor'] ?? 0),
            currency: Currency::from(strtoupper((string) ($data['currency'] ?? ''))),
            buyerVatId: isset($data['buyer_vat_id']) && is_string($data['buyer_vat_id']) ? $data['buyer_vat_id'] : null,
            occurredAt: (string) ($data['occurred_at'] ?? gmdate('c', $ts)),
        );

        if ($event->eventId === '' || $event->invoiceNumber === '') {
            throw new InvalidArgumentException('Missing event_id or invoice_number');
        }
        if ($event->amountMinor <= 0) {
            throw new InvalidArgumentException('Invoice amount_minor must be positive');
        }

        $inserted = $this->store->recordEventAndEnqueue($event, $rawPayload, $ts);
        $this->logger->log(
            'info',
            $inserted ? 'webhook_enqueued' : 'webhook_duplicate_ignored',
            $event->eventId,
            ['invoice_number' => $event->invoiceNumber, 'type' => $event->type->value],
        );

        return [
            'accepted' => true,
            'duplicate' => !$inserted,
            'event_id' => $event->eventId,
        ];
    }
}
