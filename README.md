# php-webhook-reconciliation-worker

An idempotent payment & invoice webhook reconciliation worker written in **PHP 8.1**, using backed `enum`s, `readonly` DTO properties, first-class callables, constant-time **HMAC-SHA256** verification, **NBP Table A** FX conversion, **EU VIES** VAT validation, and a **PDO SQLite** retry + dead-letter queue.

## Architecture

```
  Incoming Webhook (JSON + X-Signature-256 + X-Timestamp)
                           |
                           v
              +--------------------------+
              |  HmacSignatureVerifier   |  (hash_equals + replay window)
              +------------+-------------+
                           |
                           v
              +--------------------------+
              |    WebhookIngestor       |  (idempotent UNIQUE event_id)
              +------------+-------------+
                           |
                           v
              +--------------------------+
              | SqliteReconciliationStore|  webhook_events / invoices /
              |                          |  sync_jobs / dead_letter_jobs
              +------------+-------------+
                           |
                           v
              +--------------------------+
              |  ReconciliationWorker    |---+---> NbpExchangeRateClient
              |  - exp backoff on 5xx    |   |
              |  - DLQ on 4xx / max tries|   +---> ViesVatClient
              +--------------------------+   |
                                             +---> JsonLogger (JSONL)
```

## Quickstart

```bash
# Lint all PHP files
find src tests -type f -name '*.php' -exec php -l {} +

# Run offline unit & SQLite integration tests
php tests/run.php

# Run the CLI worker against a SQLite database
php bin/reconcile-worker ./reconciliation.sqlite
```

## License

MIT
