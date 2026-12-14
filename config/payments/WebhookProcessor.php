<?php
/**
 * Webhook ingestion: verify-then-record flow, event idempotency, and
 * translation of provider lifecycle events into local checkout status.
 */

function sf_payment_event_mark(mysqli $conn, int $eventRowId, string $status, ?string $message = null): void
{
    $message = $message !== null ? sf_payment_text($message, 500) : null;
    $now = date('Y-m-d H:i:s');
    $stmt = $conn->prepare(
        'UPDATE payment_events SET status = ?, error_message = ?, processed_at = ? WHERE event_id = ?'
    );
    $stmt->bind_param('sssi', $status, $message, $now, $eventRowId);
    $stmt->execute();
    $stmt->close();
}

/**
 * @return array<string, mixed>|null
 */
function sf_webhook_find_checkout(mysqli $conn, string $provider, array $event): ?array
{
    $reference = trim((string) ($event['checkout_reference'] ?? ''));
    $sessionId = trim((string) ($event['session_id'] ?? ''));
    $transactionId = trim((string) ($event['transaction_id'] ?? ''));

    if ($reference !== '') {
        $stmt = $conn->prepare(
            'SELECT * FROM online_checkouts WHERE provider = ? AND reference_no = ? LIMIT 1'
        );
        $stmt->bind_param('ss', $provider, $reference);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return $row;
        }
    }

    if ($sessionId !== '') {
        $stmt = $conn->prepare(
            'SELECT * FROM online_checkouts WHERE provider = ? AND provider_session_id = ? LIMIT 1'
        );
        $stmt->bind_param('ss', $provider, $sessionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return $row;
        }
    }

    if ($transactionId !== '') {
        $stmt = $conn->prepare(
            'SELECT * FROM online_checkouts WHERE provider = ? AND provider_payment_id = ? LIMIT 1'
        );
        $stmt->bind_param('ss', $provider, $transactionId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return $row;
        }
    }

    return null;
}

/**
 * Process a normalized, signature-verified gateway event.
 *
 * Returns a small result array. Transient failures are re-thrown so the
 * HTTP handler can return 5xx and let the provider retry.
 *
 * @param array<string, mixed> $event
 * @return array{http_status:int, result:string}
 */
function sf_process_payment_event(mysqli $conn, string $provider, array $event, string $rawBody): array
{
    $eventId = trim((string) ($event['event_id'] ?? ''));
    if ($eventId === '') {
        $eventId = 'sha256_' . hash('sha256', $rawBody);
    }
    $eventId = sf_payment_text($eventId, 191);

    $eventName = sf_payment_text((string) ($event['event_name'] ?? 'unknown'), 100);
    $reference = sf_payment_text((string) ($event['checkout_reference'] ?? ''), 64);
    $kind = (string) ($event['kind'] ?? 'ignored');
    if (!in_array($kind, ['paid', 'failed', 'expired', 'ignored'], true)) {
        $kind = 'ignored';
    }

    $createdAt = date('Y-m-d H:i:s');
    $eventRowId = 0;

    try {
        $stmt = $conn->prepare(
            'INSERT INTO payment_events
                (provider, provider_event_id, event_type, reference_no, status, payload, received_at)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $receivedStatus = 'received';
        $payloadReference = $reference !== '' ? $reference : null;
        $stmt->bind_param(
            'sssssss',
            $provider,
            $eventId,
            $eventName,
            $payloadReference,
            $receivedStatus,
            $rawBody,
            $createdAt
        );
        $stmt->execute();
        $eventRowId = (int) $conn->insert_id;
        $stmt->close();
    } catch (mysqli_sql_exception $e) {
        if (stripos($e->getMessage(), 'Duplicate entry') === false) {
            throw $e;
        }

        $stmt = $conn->prepare(
            'SELECT * FROM payment_events WHERE provider = ? AND provider_event_id = ? LIMIT 1'
        );
        $stmt->bind_param('ss', $provider, $eventId);
        $stmt->execute();
        $existing = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$existing) {
            throw $e;
        }

        if (in_array($existing['status'], ['processed', 'ignored'], true)) {
            return ['http_status' => 200, 'result' => 'duplicate'];
        }

        $eventRowId = (int) $existing['event_id'];
        $receivedStatus = 'received';
        $stmt = $conn->prepare(
            'UPDATE payment_events SET status = ?, error_message = NULL, processed_at = NULL WHERE event_id = ?'
        );
        $stmt->bind_param('si', $receivedStatus, $eventRowId);
        $stmt->execute();
        $stmt->close();
    }

    $checkout = sf_webhook_find_checkout($conn, $provider, $event);
    if (!$checkout) {
        sf_payment_event_mark($conn, $eventRowId, 'ignored', 'No matching online checkout was found.');
        return ['http_status' => 200, 'result' => 'ignored'];
    }

    $checkoutId = (int) $checkout['checkout_id'];
    $stmt = $conn->prepare(
        'UPDATE payment_events SET checkout_id = ?, reference_no = ? WHERE event_id = ?'
    );
    $stmt->bind_param('isi', $checkoutId, $checkout['reference_no'], $eventRowId);
    $stmt->execute();
    $stmt->close();

    if ($kind === 'ignored') {
        sf_payment_event_mark($conn, $eventRowId, 'ignored', 'Event does not change payment state: ' . $eventName);
        return ['http_status' => 200, 'result' => 'ignored'];
    }

    if ($kind === 'failed' || $kind === 'expired') {
        if ($checkout['status'] === 'paid' && !empty($checkout['payment_id'])) {
            sf_payment_event_mark($conn, $eventRowId, 'processed', 'Checkout was already paid; lifecycle event ignored.');
            return ['http_status' => 200, 'result' => 'processed'];
        }

        $newStatus = $kind === 'expired' ? 'expired' : 'failed';
        $reason = sf_payment_text('Provider reported: ' . $eventName, 500);
        $now = date('Y-m-d H:i:s');
        $stmt = $conn->prepare(
            "UPDATE online_checkouts
             SET status = ?, failure_reason = ?, updated_at = ?
             WHERE checkout_id = ? AND status IN ('pending', 'failed')"
        );
        $stmt->bind_param('sssi', $newStatus, $reason, $now, $checkoutId);
        $stmt->execute();
        $stmt->close();

        sf_payment_event_mark($conn, $eventRowId, 'processed', 'Checkout marked ' . $newStatus . '.');
        return ['http_status' => 200, 'result' => 'processed'];
    }

    // Paid event.
    if ($checkout['status'] === 'paid' && !empty($checkout['payment_id'])) {
        sf_payment_event_mark($conn, $eventRowId, 'processed', 'Checkout was already paid.');
        return ['http_status' => 200, 'result' => 'processed'];
    }
    if ($checkout['status'] === 'review' && !empty($checkout['payment_id'])) {
        $recordedTxn = trim((string) ($checkout['provider_payment_id'] ?? ''));
        $eventTxn = trim((string) ($event['transaction_id'] ?? ''));
        if ($recordedTxn === '' || $eventTxn === '' || hash_equals($recordedTxn, $eventTxn)) {
            sf_payment_event_mark($conn, $eventRowId, 'processed', 'Checkout is already under review.');
            return ['http_status' => 200, 'result' => 'processed'];
        }
        // A different gateway transaction belongs to a second charge. Let the
        // payment service flag it instead of silently discarding the event.
    }

    $checkoutAmountCents = sf_payment_cents($checkout['amount']);
    $eventAmountCents = isset($event['amount_cents']) && is_numeric($event['amount_cents'])
        ? (int) $event['amount_cents']
        : null;
    $eventCurrency = isset($event['currency']) && is_string($event['currency'])
        ? strtoupper($event['currency'])
        : '';
    $checkoutCurrency = strtoupper((string) ($checkout['currency'] ?? 'PHP'));

    $mismatch = null;
    if ($eventAmountCents !== null && $eventAmountCents > 0 && $eventAmountCents !== $checkoutAmountCents) {
        $mismatch = 'Provider amount ₱' . number_format($eventAmountCents / 100, 2)
            . ' does not match checkout amount ₱' . number_format($checkoutAmountCents / 100, 2) . '.';
    } elseif ($eventCurrency !== '' && $eventCurrency !== $checkoutCurrency) {
        $mismatch = 'Provider currency ' . $eventCurrency . ' does not match checkout currency ' . $checkoutCurrency . '.';
    }

    if ($mismatch !== null) {
        $now = date('Y-m-d H:i:s');
        $stmt = $conn->prepare(
            "UPDATE online_checkouts
             SET status = 'review', paid_at = COALESCE(paid_at, ?), failure_reason = ?, updated_at = ?
             WHERE checkout_id = ? AND status <> 'paid'"
        );
        $stmt->bind_param('sssi', $now, $mismatch, $now, $checkoutId);
        $stmt->execute();
        $stmt->close();

        sf_payment_event_mark($conn, $eventRowId, 'processed', 'Amount/currency mismatch: ' . $mismatch);
        return ['http_status' => 200, 'result' => 'review'];
    }

    try {
        $actor = sf_payment_actor(
            $conn,
            !empty($checkout['created_by']) ? (int) $checkout['created_by'] : null
        );

        $paymentDate = trim((string) ($event['paid_at'] ?? ''));
        if ($paymentDate === '' || strtotime($paymentDate) === false) {
            $paymentDate = date('Y-m-d H:i:s');
        }

        $transactionId = trim((string) ($event['transaction_id'] ?? ''));
        if ($transactionId === '') {
            $transactionId = trim((string) ($event['session_id'] ?? ''));
        }
        if ($transactionId === '') {
            $transactionId = (string) $checkout['reference_no'];
        }

        $result = sf_record_payment($conn, [
            'bill_id' => (int) $checkout['bill_id'],
            'amount_cents' => $checkoutAmountCents,
            'payment_method' => 'Online Payment',
            'payment_source' => 'online',
            'gateway' => $provider,
            'gateway_txn_id' => $transactionId,
            'reference_no' => (string) $checkout['reference_no'],
            'processed_by' => !empty($checkout['created_by']) ? (int) $checkout['created_by'] : null,
            'verified_by' => $actor,
            'verified_at' => date('Y-m-d H:i:s'),
            'payment_date' => $paymentDate,
            'checkout_id' => $checkoutId,
            'audit_actor_id' => $actor,
            'audit_extra' => 'provider event ' . $eventId,
        ]);

        if ($result['status'] === 'review') {
            sf_payment_event_mark($conn, $eventRowId, 'processed', 'Recorded with review: ' . (string) $result['review_reason']);
            return ['http_status' => 200, 'result' => 'review'];
        }

        sf_payment_event_mark(
            $conn,
            $eventRowId,
            'processed',
            $result['status'] === 'already_paid' ? 'Payment was already recorded.' : null
        );
        return ['http_status' => 200, 'result' => 'processed'];
    } catch (DomainException $e) {
        // Two webhook deliveries can race between the checkout lock and the
        // unique gateway transaction guard. If the payment now exists for the
        // same bill, link it and treat this delivery as already processed.
        $eventTxn = trim((string) ($event['transaction_id'] ?? ''));
        if ($eventTxn === '') {
            $eventTxn = trim((string) ($event['session_id'] ?? ''));
        }
        if ($eventTxn !== '') {
            $stmt = $conn->prepare(
                'SELECT payment_id, bill_id FROM payments WHERE gateway = ? AND gateway_txn_id = ? LIMIT 1'
            );
            $stmt->bind_param('ss', $provider, $eventTxn);
            $stmt->execute();
            $recordedPayment = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($recordedPayment && (int) $recordedPayment['bill_id'] === (int) $checkout['bill_id']) {
                $paymentId = (int) $recordedPayment['payment_id'];
                $now = date('Y-m-d H:i:s');
                $paidStatus = 'paid';
                $providerPaymentId = $eventTxn;
                $reason = null;
                $stmt = $conn->prepare(
                    "UPDATE online_checkouts
                     SET status = ?, payment_id = ?, provider_payment_id = COALESCE(?, provider_payment_id),
                         paid_at = COALESCE(paid_at, ?), failure_reason = ?, updated_at = ?
                     WHERE checkout_id = ? AND status <> 'paid'"
                );
                $stmt->bind_param('sissssi', $paidStatus, $paymentId, $providerPaymentId, $now, $reason, $now, $checkoutId);
                $stmt->execute();
                $stmt->close();

                sf_payment_event_mark($conn, $eventRowId, 'processed', 'Payment was already recorded by a concurrent delivery.');
                return ['http_status' => 200, 'result' => 'processed'];
            }
        }

        $reason = sf_payment_text($e->getMessage(), 500);
        $now = date('Y-m-d H:i:s');
        $stmt = $conn->prepare(
            "UPDATE online_checkouts
             SET status = 'review', paid_at = COALESCE(paid_at, ?), failure_reason = ?, updated_at = ?
             WHERE checkout_id = ? AND status <> 'paid'"
        );
        $stmt->bind_param('sssi', $now, $reason, $now, $checkoutId);
        $stmt->execute();
        $stmt->close();

        sf_payment_event_mark($conn, $eventRowId, 'processed', 'Needs review: ' . $reason);
        return ['http_status' => 200, 'result' => 'review'];
    } catch (Throwable $e) {
        sf_payment_event_mark($conn, $eventRowId, 'failed', $e->getMessage());
        throw $e;
    }
}
