<?php
/**
 * Idempotent migration: online payment support.
 *
 * Adds gateway/reference metadata to payments and creates the
 * online_checkouts and payment_events tables.
 *
 * Run from the project root:
 *   php config/migrations/20261210_online_payments.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('This migration can only be run from the command line.');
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

echo 'Online payment migration' . PHP_EOL;
echo 'Database: ' . $conn->query('SELECT DATABASE() AS db')->fetch_assoc()['db'] . PHP_EOL;

try {
    $paymentColumns = [
        'reference_no' => "ALTER TABLE payments
            ADD COLUMN reference_no VARCHAR(100) DEFAULT NULL AFTER processed_by",
        'payment_source' => "ALTER TABLE payments
            ADD COLUMN payment_source VARCHAR(20) NOT NULL DEFAULT 'manual' AFTER reference_no",
        'gateway' => "ALTER TABLE payments
            ADD COLUMN gateway VARCHAR(30) DEFAULT NULL AFTER payment_source",
        'gateway_txn_id' => "ALTER TABLE payments
            ADD COLUMN gateway_txn_id VARCHAR(191) DEFAULT NULL AFTER gateway",
        'verified_by' => "ALTER TABLE payments
            ADD COLUMN verified_by INT DEFAULT NULL AFTER gateway_txn_id",
        'verified_at' => "ALTER TABLE payments
            ADD COLUMN verified_at TIMESTAMP NULL DEFAULT NULL AFTER verified_by",
    ];

    echo 'payments columns:' . PHP_EOL;
    foreach ($paymentColumns as $column => $sql) {
        if (sf_migration_column_exists($conn, 'payments', $column)) {
            echo "  [skip] payments.{$column} already exists" . PHP_EOL;
            continue;
        }
        sf_migration_run($conn, "added payments.{$column}", $sql);
    }

    echo 'payments indexes:' . PHP_EOL;
    $paymentIndexes = [
        'idx_payments_reference' => 'ALTER TABLE payments
            ADD KEY idx_payments_reference (reference_no)',
        'uniq_payments_gateway_txn' => 'ALTER TABLE payments
            ADD UNIQUE KEY uniq_payments_gateway_txn (gateway, gateway_txn_id)',
        'idx_payments_verified_by' => 'ALTER TABLE payments
            ADD KEY idx_payments_verified_by (verified_by)',
    ];
    foreach ($paymentIndexes as $index => $sql) {
        if (sf_migration_index_exists($conn, 'payments', $index)) {
            echo "  [skip] {$index} already exists" . PHP_EOL;
            continue;
        }
        sf_migration_run($conn, "added index {$index}", $sql);
    }

    if (sf_migration_fk_exists($conn, 'payments', 'payments_verified_by_fk')) {
        echo '  [skip] payments_verified_by_fk already exists' . PHP_EOL;
    } else {
        sf_migration_run(
            $conn,
            'added foreign key payments_verified_by_fk',
            'ALTER TABLE payments
             ADD CONSTRAINT payments_verified_by_fk FOREIGN KEY (verified_by)
             REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE'
        );
    }

    if (sf_migration_table_exists($conn, 'online_checkouts')) {
        echo '  [skip] online_checkouts already exists' . PHP_EOL;
    } else {
        sf_migration_run(
            $conn,
            'created online_checkouts',
            "CREATE TABLE online_checkouts (
                checkout_id INT NOT NULL AUTO_INCREMENT,
                bill_id INT NOT NULL,
                provider VARCHAR(30) NOT NULL,
                reference_no VARCHAR(64) NOT NULL,
                provider_session_id VARCHAR(191) DEFAULT NULL,
                provider_payment_id VARCHAR(191) DEFAULT NULL,
                checkout_url VARCHAR(1000) DEFAULT NULL,
                amount DECIMAL(10,2) NOT NULL,
                currency CHAR(3) NOT NULL DEFAULT 'PHP',
                status VARCHAR(20) NOT NULL DEFAULT 'pending',
                payment_id INT DEFAULT NULL,
                created_by INT DEFAULT NULL,
                created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                expires_at TIMESTAMP NULL DEFAULT NULL,
                paid_at TIMESTAMP NULL DEFAULT NULL,
                failure_reason VARCHAR(500) DEFAULT NULL,
                metadata LONGTEXT DEFAULT NULL,
                PRIMARY KEY (checkout_id),
                UNIQUE KEY uniq_checkout_reference (reference_no),
                UNIQUE KEY uniq_checkout_provider_session (provider, provider_session_id),
                KEY idx_checkout_bill_status (bill_id, status),
                KEY idx_checkout_payment (payment_id),
                KEY idx_checkout_created_by (created_by),
                CONSTRAINT online_checkouts_ibfk_1 FOREIGN KEY (bill_id)
                    REFERENCES bills (bill_id) ON DELETE CASCADE ON UPDATE CASCADE,
                CONSTRAINT online_checkouts_ibfk_2 FOREIGN KEY (payment_id)
                    REFERENCES payments (payment_id) ON DELETE SET NULL ON UPDATE CASCADE,
                CONSTRAINT online_checkouts_ibfk_3 FOREIGN KEY (created_by)
                    REFERENCES users (user_id) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    }

    if (sf_migration_table_exists($conn, 'payment_events')) {
        echo '  [skip] payment_events already exists' . PHP_EOL;
    } else {
        sf_migration_run(
            $conn,
            'created payment_events',
            "CREATE TABLE payment_events (
                event_id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
                provider VARCHAR(30) NOT NULL,
                provider_event_id VARCHAR(191) NOT NULL,
                event_type VARCHAR(100) NOT NULL,
                reference_no VARCHAR(64) DEFAULT NULL,
                checkout_id INT DEFAULT NULL,
                status VARCHAR(20) NOT NULL DEFAULT 'received',
                payload LONGTEXT NOT NULL,
                error_message VARCHAR(500) DEFAULT NULL,
                received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
                processed_at TIMESTAMP NULL DEFAULT NULL,
                PRIMARY KEY (event_id),
                UNIQUE KEY uniq_payment_event (provider, provider_event_id),
                KEY idx_payment_events_checkout (checkout_id),
                KEY idx_payment_events_reference (reference_no),
                CONSTRAINT payment_events_ibfk_1 FOREIGN KEY (checkout_id)
                    REFERENCES online_checkouts (checkout_id) ON DELETE SET NULL ON UPDATE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci"
        );
    }

    echo PHP_EOL . 'Migration complete.' . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, PHP_EOL . 'Migration failed: ' . $e->getMessage() . PHP_EOL);
    exit(1);
}
