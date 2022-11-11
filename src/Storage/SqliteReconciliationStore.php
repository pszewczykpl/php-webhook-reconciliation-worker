<?php

declare(strict_types=1);

namespace Pszewczyk\Reconciliation\Storage;

use PDO;
use Pszewczyk\Reconciliation\Dto\InvoiceRecord;
use Pszewczyk\Reconciliation\Dto\SyncJob;
use Pszewczyk\Reconciliation\Dto\WebhookEvent;
use Pszewczyk\Reconciliation\Enum\Currency;
use Pszewczyk\Reconciliation\Enum\JobState;
use Pszewczyk\Reconciliation\Enum\ReconciliationStatus;

final class SqliteReconciliationStore
{
    private readonly PDO $pdo;

    public function __construct(string $dsn = 'sqlite::memory:')
    {
        $this->pdo = new PDO($dsn);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec('PRAGMA foreign_keys = ON;');
        $this->migrate();
    }

    private function migrate(): void
    {
        $this->pdo->exec('
            CREATE TABLE IF NOT EXISTS webhook_events (
                event_id TEXT PRIMARY KEY,
                event_type TEXT NOT NULL,
                invoice_number TEXT NOT NULL,
                payload_json TEXT NOT NULL,
                received_at INTEGER NOT NULL
            );
            CREATE TABLE IF NOT EXISTS invoices (
                invoice_number TEXT PRIMARY KEY,
                amount_minor INTEGER NOT NULL,
                currency TEXT NOT NULL,
                settled_pln_minor INTEGER NULL,
                fx_rate REAL NULL,
                vat_valid INTEGER NULL,
                status TEXT NOT NULL,
                updated_at INTEGER NOT NULL
            );
            CREATE TABLE IF NOT EXISTS sync_jobs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                event_id TEXT NOT NULL UNIQUE,
                payload_json TEXT NOT NULL,
                state TEXT NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                max_attempts INTEGER NOT NULL DEFAULT 3,
                next_run_at INTEGER NOT NULL,
                last_error TEXT NULL
            );
            CREATE TABLE IF NOT EXISTS dead_letter_jobs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                event_id TEXT NOT NULL,
                payload_json TEXT NOT NULL,
                attempts INTEGER NOT NULL,
                reason TEXT NOT NULL,
                failed_at INTEGER NOT NULL
            );
        ');
    }

    public function recordEventAndEnqueue(WebhookEvent $event, string $rawPayload, int $now, int $maxAttempts = 3): bool
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare('
                INSERT OR IGNORE INTO webhook_events (event_id, event_type, invoice_number, payload_json, received_at)
                VALUES (:event_id, :event_type, :invoice_number, :payload_json, :received_at)
            ');
            $stmt->execute([
                ':event_id' => $event->eventId,
                ':event_type' => $event->type->value,
                ':invoice_number' => $event->invoiceNumber,
                ':payload_json' => $rawPayload,
                ':received_at' => $now,
            ]);

            if ($stmt->rowCount() === 0) {
                $this->pdo->commit();
                return false;
            }

            $invStmt = $this->pdo->prepare('
                INSERT OR IGNORE INTO invoices (invoice_number, amount_minor, currency, status, updated_at)
                VALUES (:invoice_number, :amount_minor, :currency, :status, :updated_at)
            ');
            $invStmt->execute([
                ':invoice_number' => $event->invoiceNumber,
                ':amount_minor' => $event->amountMinor,
                ':currency' => $event->currency->value,
                ':status' => ReconciliationStatus::PENDING->value,
                ':updated_at' => $now,
            ]);

            $jobStmt = $this->pdo->prepare('
                INSERT INTO sync_jobs (event_id, payload_json, state, attempts, max_attempts, next_run_at)
                VALUES (:event_id, :payload_json, :state, 0, :max_attempts, :next_run_at)
            ');
            $jobStmt->execute([
                ':event_id' => $event->eventId,
                ':payload_json' => $rawPayload,
                ':state' => JobState::QUEUED->value,
                ':max_attempts' => $maxAttempts,
                ':next_run_at' => $now,
            ]);

            $this->pdo->commit();
            return true;
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * @return list<SyncJob>
     */
    public function fetchDueJobs(int $now, int $limit = 10): array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, event_id, payload_json, state, attempts, max_attempts, next_run_at
            FROM sync_jobs
            WHERE state = :state AND next_run_at <= :now
            ORDER BY next_run_at ASC, id ASC
            LIMIT :lim
        ');
        $stmt->bindValue(':state', JobState::QUEUED->value, PDO::PARAM_STR);
        $stmt->bindValue(':now', $now, PDO::PARAM_INT);
        $stmt->bindValue(':lim', $limit, PDO::PARAM_INT);
        $stmt->execute();

        $jobs = [];
        while (($row = $stmt->fetch(PDO::FETCH_ASSOC)) !== false) {
            $jobs[] = new SyncJob(
                id: (int) $row['id'],
                eventId: (string) $row['event_id'],
                payloadJson: (string) $row['payload_json'],
                state: JobState::from((string) $row['state']),
                attempts: (int) $row['attempts'],
                maxAttempts: (int) $row['max_attempts'],
                nextRunAt: (int) $row['next_run_at'],
            );
        }
        return $jobs;
    }

    public function markInvoiceReconciled(
        string $invoiceNumber,
        int $settledPlnMinor,
        float $fxRate,
        ?bool $vatValid,
        ReconciliationStatus $status,
        int $now,
    ): void {
        $stmt = $this->pdo->prepare('
            UPDATE invoices
            SET settled_pln_minor = :pln, fx_rate = :fx, vat_valid = :vat, status = :status, updated_at = :now
            WHERE invoice_number = :inv
        ');
        $stmt->execute([
            ':pln' => $settledPlnMinor,
            ':fx' => $fxRate,
            ':vat' => $vatValid === null ? null : ($vatValid ? 1 : 0),
            ':status' => $status->value,
            ':now' => $now,
            ':inv' => $invoiceNumber,
        ]);
    }

    public function markJobCompleted(int $jobId): void
    {
        $stmt = $this->pdo->prepare('UPDATE sync_jobs SET state = :state, attempts = attempts + 1 WHERE id = :id');
        $stmt->execute([':state' => JobState::COMPLETED->value, ':id' => $jobId]);
    }

    public function scheduleRetry(int $jobId, int $nextRunAt, string $error): void
    {
        $stmt = $this->pdo->prepare('
            UPDATE sync_jobs
            SET attempts = attempts + 1, next_run_at = :next_run_at, last_error = :err
            WHERE id = :id
        ');
        $stmt->execute([':next_run_at' => $nextRunAt, ':err' => $error, ':id' => $jobId]);
    }

    public function moveToDeadLetter(SyncJob $job, string $reason, int $now): void
    {
        $this->pdo->beginTransaction();
        try {
            $upd = $this->pdo->prepare('
                UPDATE sync_jobs SET state = :state, attempts = attempts + 1, last_error = :err WHERE id = :id
            ');
            $upd->execute([':state' => JobState::DEAD_LETTER->value, ':err' => $reason, ':id' => $job->id]);

            $ins = $this->pdo->prepare('
                INSERT INTO dead_letter_jobs (event_id, payload_json, attempts, reason, failed_at)
                VALUES (:event_id, :payload_json, :attempts, :reason, :failed_at)
            ');
            $ins->execute([
                ':event_id' => $job->eventId,
                ':payload_json' => $job->payloadJson,
                ':attempts' => $job->attempts + 1,
                ':reason' => $reason,
                ':failed_at' => $now,
            ]);
            $this->pdo->commit();
        } catch (\Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function findInvoice(string $invoiceNumber): ?InvoiceRecord
    {
        $stmt = $this->pdo->prepare('SELECT * FROM invoices WHERE invoice_number = :inv');
        $stmt->execute([':inv' => $invoiceNumber]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if ($row === false) {
            return null;
        }
        return new InvoiceRecord(
            invoiceNumber: (string) $row['invoice_number'],
            amountMinor: (int) $row['amount_minor'],
            currency: Currency::from((string) $row['currency']),
            settledPlnMinor: $row['settled_pln_minor'] === null ? null : (int) $row['settled_pln_minor'],
            fxRate: $row['fx_rate'] === null ? null : (float) $row['fx_rate'],
            vatValid: $row['vat_valid'] === null ? null : ((int) $row['vat_valid'] === 1),
            status: ReconciliationStatus::from((string) $row['status']),
        );
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function listDeadLetters(): array
    {
        $stmt = $this->pdo->query('SELECT event_id, attempts, reason, failed_at FROM dead_letter_jobs ORDER BY id ASC');
        return $stmt === false ? [] : $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
