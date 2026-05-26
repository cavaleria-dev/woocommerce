<?php

declare(strict_types=1);

namespace WcMs\Tests;

use PDO;
use WcMs\Queue\JobRepository;

final class JobRepositoryTest extends TestCase
{
    private PDO $pdo;

    public function setUp(): void
    {
        parent::setUp();
        $this->pdo = new PDO('sqlite::memory:');
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->pdo->exec(
            'CREATE TABLE jobs (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                type TEXT NOT NULL,
                status TEXT NOT NULL DEFAULT "queued",
                payload TEXT NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                max_attempts INTEGER NOT NULL DEFAULT 3,
                available_at TEXT NOT NULL,
                reserved_at TEXT NULL,
                processed_at TEXT NULL,
                last_error TEXT NULL,
                created_at TEXT NOT NULL,
                updated_at TEXT NOT NULL
            )'
        );
    }

    public function testEnqueueAndClaimOldestAvailableJob(): void
    {
        $repository = new JobRepository($this->pdo);
        $jobId = $repository->enqueue('process_woo_order_webhook', ['event_id' => 10], 3);

        $claimed = $repository->claimNext();

        $this->assertSame($jobId, (int) $claimed['id']);
        $this->assertSame('process_woo_order_webhook', $claimed['type']);
        $this->assertSame(['event_id' => 10], json_decode($claimed['payload'], true));
        $this->assertSame(1, (int) $claimed['attempts']);
        $this->assertSame('processing', $claimed['status']);
    }

    public function testMarkFailedRequeuesUntilMaxAttempts(): void
    {
        $repository = new JobRepository($this->pdo);
        $jobId = $repository->enqueue('process_woo_order_webhook', ['event_id' => 10], 2);

        $claimed = $repository->claimNext();
        $repository->markFailed((int) $claimed['id'], 'temporary failure');
        $requeued = $this->pdo->query('SELECT status, last_error FROM jobs WHERE id = ' . $jobId)->fetch(PDO::FETCH_ASSOC);

        $claimedAgain = $repository->claimNext();
        $repository->markFailed((int) $claimedAgain['id'], 'permanent failure');
        $failed = $this->pdo->query('SELECT status, last_error FROM jobs WHERE id = ' . $jobId)->fetch(PDO::FETCH_ASSOC);

        $this->assertSame('queued', $requeued['status']);
        $this->assertSame('temporary failure', $requeued['last_error']);
        $this->assertSame('failed', $failed['status']);
        $this->assertSame('permanent failure', $failed['last_error']);
    }
}
