<?php
/**
 * Idempotent migration: admin-controlled subscription approvals and notifications.
 *
 * Adds an application decision lifecycle to accounts while preserving the
 * existing service lifecycle in accounts.status, plus a notification ledger.
 *
 * Run from the project root AFTER taking a database backup:
 *   php config/migrations/20261213_subscription_approvals.php --confirm
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This migration can only be run from the command line.');
}

if (!in_array('--confirm', $argv ?? [], true)) {
    fwrite(STDERR, "This migration changes the database schema.\n");
    fwrite(STDERR, "Take a backup first, then re-run with --confirm.\n");
    exit(2);
}

require_once __DIR__ . '/../db.php';

/**
 * @param mysqli $conn
 */
function sf_migration_table_exists(mysqli $conn, string $table): bool
{
    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS total FROM information_schema.tables
         WHERE table_schema = DATABASE() AND table_name = ?'
    );
    $stmt->bind_param('s', $table);
    $stmt->execute();
    $total = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();
    return $total > 0;
}

/**
 * @param mysqli $conn
 */
function sf_migration_column_exists(mysqli $conn, string $table, string $column): bool
{
    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS total FROM information_schema.columns
         WHERE table_schema = DATABASE() AND table_name = ? AND column_name = ?'
    );
    $stmt->bind_param('ss', $table, $column);
    $stmt->execute();
    $total = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();
    return $total > 0;
}

/**
 * @param mysqli $conn
 */
function sf_migration_index_exists(mysqli $conn, string $table, string $index): bool
{
    $stmt = $conn->prepare(
        'SELECT COUNT(*) AS total FROM information_schema.statistics
         WHERE table_schema = DATABASE() AND table_name = ? AND index_name = ?'
    );
    $stmt->bind_param('ss', $table, $index);
    $stmt->execute();
    $total = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();
    return $total > 0;
}

/**
 * @param mysqli $conn
 */
function sf_migration_fk_exists(mysqli $conn, string $table, string $constraint): bool
{
    $stmt = $conn->prepare(
        "SELECT COUNT(*) AS total FROM information_schema.table_constraints
         WHERE constraint_schema = DATABASE() AND table_name = ?
           AND constraint_name = ? AND constraint_type = 'FOREIGN KEY'"
    );
    $stmt->bind_param('ss', $table, $constraint);
    $stmt->execute();
    $total = (int) ($stmt->get_result()->fetch_assoc()['total'] ?? 0);
    $stmt->close();
    return $total > 0;
}

/**
 * @param mysqli $conn
 */
function sf_migration_run(mysqli $conn, string $description, string $sql): void
{
    $conn->query($sql);
    echo "  [ok] {$description}" . PHP_EOL;
}

echo 'Subscription approval migration' . PHP_EOL;
echo 'Database: ' . $conn->query('SELECT DATABASE() AS db')->fetch_assoc()['db'] . PHP_EOL;

try {
    echo 'accounts application columns:' . PHP_EOL;
    $columns = [
        'application_status' => "ALTER TABLE accounts
            ADD COLUMN application_status ENUM('Pending','Under Review','Approved','Rejected')
            NOT NULL DEFAULT 'Pending' AFTER status",
        'submitted_at' => "ALTER TABLE accounts
            ADD COLUMN submitted_at DATETIME NULL DEFAULT NULL AFTER application_status",
        'reviewed_by' => "ALTER TABLE accounts
            ADD COLUMN reviewed_by INT NULL DEFAULT NULL AFTER submitted_at",
        'reviewed_at' => "ALTER TABLE accounts
            ADD COLUMN reviewed_at DATETIME NULL DEFAULT NULL AFTER reviewed_by",
        'decision_remarks' => "ALTER TABLE accounts
            ADD COLUMN decision_remarks TEXT NULL AFTER reviewed_at",
        'rejection_reason' => "ALTER TABLE accounts
            ADD COLUMN rejection_reason TEXT NULL AFTER decision_remarks",
        'activated_at' => "ALTER TABLE accounts
            ADD COLUMN activated_at DATETIME NULL DEFAULT NULL AFTER rejection_reason",
    ];
    foreach ($columns as $column => $sql) {
        if (sf_migration_column_exists($conn, 'accounts', $column)) {
            echo "  [skip] accounts.{$column} already exists" . PHP_EOL;
            continue;
        }
        sf_migration_run($conn, "added accounts.{$column}", $sql);
    }

    echo 'accounts application indexes:' . PHP_EOL;
    if (sf_migration_index_exists($conn, 'accounts', 'idx_accounts_application_status')) {
        echo '  [skip] idx_accounts_application_status already exists' . PHP_EOL;
    } else {
        sf_migration_run(
            $conn,
            'added index idx_accounts_application_status',
            'ALTER TABLE accounts
             ADD KEY idx_accounts_application_status (application_status, submitted_at)'
        );
    }

    if (sf_migration_index_exists($conn, 'accounts', 'idx_accounts_reviewed_by')) {
        echo '  [skip] idx_accounts_reviewed_by already exists' . PHP_EOL;
    } else {
        sf_migration_run(
            $conn,
            'added index idx_accounts_reviewed_by',
            'ALTER TABLE accounts ADD KEY idx_accounts_reviewed_by (reviewed_by)'
        );
    }

    if (sf_migration_fk_exists($conn, 'accounts', 'accounts_reviewed_by_fk')) {
        echo '  [skip] accounts_reviewed_by_fk already exists' . PHP_EOL;
    } else {
        sf_migration_run(
            $conn,
            'added foreign key accounts_reviewed_by_fk',
            'ALTER TABLE accounts
             ADD CONSTRAINT accounts_reviewed_by_fk FOREIGN KEY (reviewed_by)
             REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE'
        );
    }

    echo 'legacy application backfill:' . PHP_EOL;
    $backfill = "UPDATE accounts
        SET application_status = CASE
                WHEN status IN ('Active','Inactive') THEN 'Approved'
                WHEN status = 'Rejected' THEN 'Rejected'
                ELSE 'Pending'
            END,
            submitted_at = COALESCE(TIMESTAMP(start_date), CURRENT_TIMESTAMP),
            reviewed_at = CASE
                WHEN status IN ('Active','Inactive') THEN TIMESTAMP(start_date)
                ELSE NULL
            END,
            activated_at = CASE
                WHEN status = 'Active' THEN TIMESTAMP(start_date)
                ELSE NULL
            END
        WHERE submitted_at IS NULL";
    $conn->query($backfill);
    echo '  [ok] backfilled ' . $conn->affected_rows . ' legacy account(s)' . PHP_EOL;

    if (sf_migration_table_exists($conn, 'application_notifications')) {
        echo '  [skip] application_notifications already exists' . PHP_EOL;
    } else {
        sf_migration_run(
            $conn,
            'created application_notifications',
            "CREATE TABLE application_notifications (
                notification_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                account_id INT NOT NULL,
                event_type ENUM('approved','rejected') NOT NULL,
                channel ENUM('email','sms') NOT NULL,
                recipient VARCHAR(191) NOT NULL,
                status ENUM('pending','sending','sent','simulated','failed','skipped')
                    NOT NULL DEFAULT 'pending',
                provider VARCHAR(50) NOT NULL,
                subject VARCHAR(255) DEFAULT NULL,
                body MEDIUMTEXT DEFAULT NULL,
                alt_body MEDIUMTEXT DEFAULT NULL,
                provider_message_id VARCHAR(191) DEFAULT NULL,
                attempt_count INT UNSIGNED NOT NULL DEFAULT 0,
                error_message VARCHAR(1000) DEFAULT NULL,
                queued_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                last_attempt_at TIMESTAMP NULL DEFAULT NULL,
                sent_at TIMESTAMP NULL DEFAULT NULL,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
                    ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (notification_id),
                UNIQUE KEY uniq_application_notification (account_id, event_type, channel),
                KEY idx_application_notifications_status (status),
                KEY idx_application_notifications_queued (queued_at),
                CONSTRAINT application_notifications_account_fk
                    FOREIGN KEY (account_id) REFERENCES accounts (account_id)
                    ON DELETE CASCADE ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    }

    echo PHP_EOL . 'Application status summary:' . PHP_EOL;
    $summary = $conn->query(
        'SELECT application_status, COUNT(*) AS total FROM accounts GROUP BY application_status ORDER BY application_status'
    );
    while ($row = $summary->fetch_assoc()) {
        echo '  ' . str_pad($row['application_status'], 14) . ' ' . $row['total'] . PHP_EOL;
    }
    $notificationCount = (int) $conn->query('SELECT COUNT(*) AS total FROM application_notifications')->fetch_assoc()['total'];
    echo 'Notification records: ' . $notificationCount . PHP_EOL;

    echo PHP_EOL . 'Migration complete.' . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, PHP_EOL . 'Migration failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
