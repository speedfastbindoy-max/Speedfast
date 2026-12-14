<?php
/**
 * Shared payment recording rules used by both the manual cashier form and
 * gateway webhooks.
 */

function sf_payment_text(string $value, int $maxLength): string
{
    $value = trim($value);
    if ($value === '') {
        return '';
    }

    if (function_exists('mb_substr')) {
        return mb_substr($value, 0, $maxLength, 'UTF-8');
    }

    return substr($value, 0, $maxLength);
}

function sf_payment_cents(mixed $value): int
{
    return (int) round(((float) $value) * 100);
}

function sf_payment_receipt_no(): string
{
    return 'RCP-' . strtoupper(bin2hex(random_bytes(8)));
}

/**
 * Resolve a valid audit actor. audit_log.user_id is NOT NULL, so webhook
 * processing cannot leave this empty.
 */
function sf_payment_actor(mysqli $conn, ?int $preferredUserId = null): int
{
    if ($preferredUserId !== null && $preferredUserId > 0) {
        $stmt = $conn->prepare('SELECT user_id FROM users WHERE user_id = ? LIMIT 1');
        $stmt->bind_param('i', $preferredUserId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        if ($row) {
            return (int) $row['user_id'];
        }
    }

    $admin = $conn->query("SELECT user_id FROM users WHERE role = 'Admin' ORDER BY user_id ASC LIMIT 1")
        ->fetch_assoc();
    if (!$admin) {
        throw new RuntimeException('No Admin user is available for payment audit logging.');
    }

    return (int) $admin['user_id'];
}

/**
 * Mark pending checkout links past their stored expiry as expired.
 * PayMongo does not send an expiry webhook, so this keeps the ledger honest.
 */
function sf_expire_stale_checkouts(mysqli $conn): int
{
    $now = date('Y-m-d H:i:s');
    $stmt = $conn->prepare(
        "UPDATE online_checkouts
         SET status = 'expired',
             failure_reason = 'Checkout link expired without payment.',
             updated_at = ?
         WHERE status = 'pending' AND expires_at IS NOT NULL AND expires_at < ?"
    );
    $stmt->bind_param('ss', $now, $now);
    $stmt->execute();
    $affected = $stmt->affected_rows;
    $stmt->close();

    return $affected;
}

/**
 * Record a payment against a bill and keep the bill, receipt, online checkout,
 * and audit log in sync inside one database transaction.
 *
 * Required options:
 *   bill_id, amount_cents, payment_method, audit_actor_id
 *
 * Optional options:
 *   payment_date, processed_by, reference_no, payment_source (manual|online),
 *   gateway, gateway_txn_id, verified_by, verified_at, receipt_no,
 *   checkout_id, audit_extra
 *
 * @return array{status:string, payment_id:int, receipt_no:string, amount_cents:int, remaining_cents:int, review_reason:?string}
 */
function sf_record_payment(mysqli $conn, array $options): array
{
    $billId = (int) ($options['bill_id'] ?? 0);
    $amountCents = (int) ($options['amount_cents'] ?? 0);
    $method = sf_payment_text((string) ($options['payment_method'] ?? ''), 50);
    $source = (($options['payment_source'] ?? 'manual') === 'online') ? 'online' : 'manual';
    $gateway = $source === 'online' ? sf_payment_text((string) ($options['gateway'] ?? ''), 30) : '';
    $gatewayTxnId = $source === 'online' ? sf_payment_text((string) ($options['gateway_txn_id'] ?? ''), 191) : '';
    $referenceNo = sf_payment_text((string) ($options['reference_no'] ?? ''), 100);
    $receiptNo = sf_payment_text((string) ($options['receipt_no'] ?? ''), 50);
    $processedBy = !empty($options['processed_by']) ? (int) $options['processed_by'] : null;
    $verifiedBy = !empty($options['verified_by']) ? (int) $options['verified_by'] : null;
    $auditActorId = (int) ($options['audit_actor_id'] ?? ($verifiedBy ?? $processedBy ?? 0));
    $checkoutId = !empty($options['checkout_id']) ? (int) $options['checkout_id'] : null;
    $auditExtra = trim((string) ($options['audit_extra'] ?? ''));

    $paymentDate = trim((string) ($options['payment_date'] ?? ''));
    if ($paymentDate === '' || strtotime($paymentDate) === false) {
        $paymentDate = date('Y-m-d H:i:s');
    } else {
        $paymentDate = date('Y-m-d H:i:s', strtotime($paymentDate));
    }

    $verifiedAt = trim((string) ($options['verified_at'] ?? ''));
    if ($verifiedAt === '' || strtotime($verifiedAt) === false) {
        $verifiedAt = $verifiedBy !== null ? $paymentDate : null;
    } else {
        $verifiedAt = date('Y-m-d H:i:s', strtotime($verifiedAt));
    }

    if ($billId < 1) {
        throw new DomainException('Bill not found.');
    }
    if ($amountCents <= 0) {
        throw new DomainException('Payment amount must be greater than zero.');
    }
    if ($method === '') {
        throw new DomainException('Payment method is required.');
    }
    if ($source === 'online' && $gateway === '') {
        throw new DomainException('Payment gateway is required for online payments.');
    }
    if ($source === 'online' && $gatewayTxnId === '') {
        $gatewayTxnId = $referenceNo;
    }
    if ($source === 'online' && $gatewayTxnId === '') {
        throw new DomainException('Gateway transaction reference is required.');
    }
    if ($auditActorId < 1) {
        throw new RuntimeException('A valid audit user is required.');
    }
    if ($receiptNo === '') {
        $receiptNo = sf_payment_receipt_no();
    }
    if ($verifiedBy === null && $source === 'online') {
        $verifiedBy = $auditActorId;
        $verifiedAt = $verifiedAt ?? $paymentDate;
    }

    $conn->begin_transaction();

    try {
        $checkout = null;
        if ($checkoutId !== null) {
            $stmt = $conn->prepare('SELECT * FROM online_checkouts WHERE checkout_id = ? FOR UPDATE');
            $stmt->bind_param('i', $checkoutId);
            $stmt->execute();
            $checkout = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if (!$checkout) {
                throw new DomainException('Online checkout not found.');
            }
            if ($billId !== (int) $checkout['bill_id']) {
                throw new DomainException('Online checkout does not match the bill.');
            }

            if ($checkout['status'] === 'paid' && !empty($checkout['payment_id'])) {
                $paymentId = (int) $checkout['payment_id'];
                $existingReceipt = sf_payment_receipt_for_payment($conn, $paymentId);
                $conn->commit();
                return [
                    'status' => 'already_paid',
                    'payment_id' => $paymentId,
                    'receipt_no' => $existingReceipt,
                    'amount_cents' => 0,
                    'remaining_cents' => 0,
                    'review_reason' => null,
                ];
            }
        }

        // Hard idempotency guard: one gateway transaction can only become one
        // local payment, even if two webhook deliveries race.
        if ($source === 'online' && $gatewayTxnId !== '') {
            $stmt = $conn->prepare(
                'SELECT payment_id FROM payments WHERE gateway = ? AND gateway_txn_id = ? LIMIT 1'
            );
            $stmt->bind_param('ss', $gateway, $gatewayTxnId);
            $stmt->execute();
            $existing = $stmt->get_result()->fetch_assoc();
            $stmt->close();

            if ($existing) {
                $paymentId = (int) $existing['payment_id'];
                if ($checkout !== null) {
                    $now = date('Y-m-d H:i:s');
                    $checkoutStatus = 'paid';
                    $providerPaymentId = $gatewayTxnId;
                    $reason = null;
                    $stmt = $conn->prepare(
                        'UPDATE online_checkouts
                         SET status = ?, payment_id = ?, provider_payment_id = COALESCE(?, provider_payment_id),
                             paid_at = COALESCE(paid_at, ?), failure_reason = ?, updated_at = ?
                         WHERE checkout_id = ?'
                    );
                    $stmt->bind_param(
                        'sissssi',
                        $checkoutStatus,
                        $paymentId,
                        $providerPaymentId,
                        $now,
                        $reason,
                        $now,
                        $checkoutId
                    );
                    $stmt->execute();
                    $stmt->close();
                }
                $existingReceipt = sf_payment_receipt_for_payment($conn, $paymentId);
                $conn->commit();
                return [
                    'status' => 'already_paid',
                    'payment_id' => $paymentId,
                    'receipt_no' => $existingReceipt,
                    'amount_cents' => 0,
                    'remaining_cents' => 0,
                    'review_reason' => null,
                ];
            }
        }

        $stmt = $conn->prepare('SELECT bill_id, total_amount FROM bills WHERE bill_id = ? FOR UPDATE');
        $stmt->bind_param('i', $billId);
        $stmt->execute();
        $bill = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        if (!$bill) {
            throw new DomainException('Bill not found.');
        }

        $stmt = $conn->prepare('SELECT COALESCE(SUM(amount_paid), 0) AS paid_total FROM payments WHERE bill_id = ?');
        $stmt->bind_param('i', $billId);
        $stmt->execute();
        $paidRow = $stmt->get_result()->fetch_assoc();
        $stmt->close();

        $totalCents = sf_payment_cents($bill['total_amount']);
        $paidCents = sf_payment_cents($paidRow['paid_total'] ?? 0);
        $balanceCents = max(0, $totalCents - $paidCents);

        if ($balanceCents <= 0) {
            if ($source === 'online') {
                $reason = 'The bill was already fully paid before this online payment was confirmed. Review for refund or credit.';
                $now = date('Y-m-d H:i:s');
                if ($checkout !== null) {
                    $stmt = $conn->prepare(
                        "UPDATE online_checkouts
                         SET status = 'review', paid_at = COALESCE(paid_at, ?), failure_reason = ?, updated_at = ?
                         WHERE checkout_id = ?"
                    );
                    $stmt->bind_param('sssi', $now, $reason, $now, $checkoutId);
                    $stmt->execute();
                    $stmt->close();
                }
                $conn->commit();
                return [
                    'status' => 'review',
                    'payment_id' => 0,
                    'receipt_no' => '',
                    'amount_cents' => 0,
                    'remaining_cents' => 0,
                    'review_reason' => $reason,
                ];
            }

            throw new DomainException('This bill is already fully paid.');
        }

        $recordCents = $amountCents;
        $reviewReason = null;
        if ($source === 'online' && $amountCents > $balanceCents) {
            $recordCents = $balanceCents;
            $overpay = ($amountCents - $balanceCents) / 100;
            $reviewReason = 'Online payment exceeded the outstanding balance by ₱'
                . number_format($overpay, 2)
                . '. Review for refund or credit.';
        }

        $recordAmount = $recordCents / 100;
        $reference = $referenceNo !== '' ? $referenceNo : null;
        $gatewayName = $source === 'online' ? $gateway : null;
        $gatewayTxn = $source === 'online' ? $gatewayTxnId : null;

        $stmt = $conn->prepare(
            'INSERT INTO payments
                (bill_id, amount_paid, payment_date, payment_method, processed_by,
                 reference_no, payment_source, gateway, gateway_txn_id, verified_by, verified_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->bind_param(
            'idssissssis',
            $billId,
            $recordAmount,
            $paymentDate,
            $method,
            $processedBy,
            $reference,
            $source,
            $gatewayName,
            $gatewayTxn,
            $verifiedBy,
            $verifiedAt
        );

        try {
            $stmt->execute();
        } catch (mysqli_sql_exception $e) {
            $stmt->close();
            if ((int) $e->getCode() === 1062) {
                throw new DomainException('This gateway transaction was already recorded.');
            }
            throw $e;
        }

        $paymentId = (int) $conn->insert_id;
        $stmt->close();

        $newPaidCents = $paidCents + $recordCents;
        $newBalanceCents = max(0, $totalCents - $newPaidCents);
        $newPaid = $newPaidCents / 100;
        $newBalance = $newBalanceCents / 100;
        $status = $newBalanceCents === 0 ? 'Paid' : 'Partially Paid';

        $stmt = $conn->prepare('UPDATE bills SET amount_paid = ?, remaining_balance = ?, status = ? WHERE bill_id = ?');
        $stmt->bind_param('ddsi', $newPaid, $newBalance, $status, $billId);
        $stmt->execute();
        $stmt->close();

        $stmt = $conn->prepare('INSERT INTO payment_receipts (payment_id, receipt_number, issued_at) VALUES (?, ?, ?)');
        $stmt->bind_param('iss', $paymentId, $receiptNo, $paymentDate);
        $stmt->execute();
        $stmt->close();

        if ($checkout !== null) {
            $checkoutStatus = $reviewReason === null ? 'paid' : 'review';
            $providerPaymentId = $gatewayTxnId !== '' ? $gatewayTxnId : null;
            $failureReason = $reviewReason;
            $now = date('Y-m-d H:i:s');
            $stmt = $conn->prepare(
                'UPDATE online_checkouts
                 SET status = ?, payment_id = ?, provider_payment_id = COALESCE(?, provider_payment_id),
                     paid_at = ?, failure_reason = ?, updated_at = ?
                 WHERE checkout_id = ?'
            );
            $stmt->bind_param(
                'sissssi',
                $checkoutStatus,
                $paymentId,
                $providerPaymentId,
                $paymentDate,
                $failureReason,
                $now,
                $checkoutId
            );
            $stmt->execute();
            $stmt->close();
        }

        $details = sprintf(
            'Receipt %s; bill #%d; amount ₱%s; method %s; remaining ₱%s',
            $receiptNo,
            $billId,
            number_format($recordAmount, 2, '.', ''),
            $method,
            number_format($newBalance, 2, '.', '')
        );

        if ($source === 'online') {
            $details .= sprintf(
                '; source online; gateway %s; ref %s; txn %s',
                $gateway,
                $checkout['reference_no'] ?? ($referenceNo !== '' ? $referenceNo : 'n/a'),
                $gatewayTxnId
            );
        }
        if ($reviewReason !== null) {
            $details .= '; review: ' . $reviewReason;
        }
        if ($auditExtra !== '') {
            $details .= '; ' . $auditExtra;
        }

        $actionName = 'PAYMENT';
        $stmt = $conn->prepare('INSERT INTO audit_log (user_id, action, details, log_time) VALUES (?, ?, ?, ?)');
        $stmt->bind_param('isss', $auditActorId, $actionName, $details, $paymentDate);
        $stmt->execute();
        $stmt->close();

        $conn->commit();

        return [
            'status' => $reviewReason === null ? 'recorded' : 'review',
            'payment_id' => $paymentId,
            'receipt_no' => $receiptNo,
            'amount_cents' => $recordCents,
            'remaining_cents' => $newBalanceCents,
            'review_reason' => $reviewReason,
        ];
    } catch (Throwable $e) {
        try {
            $conn->rollback();
        } catch (Throwable $ignored) {
        }
        throw $e;
    }
}

function sf_payment_receipt_for_payment(mysqli $conn, int $paymentId): string
{
    $stmt = $conn->prepare('SELECT receipt_number FROM payment_receipts WHERE payment_id = ? LIMIT 1');
    $stmt->bind_param('i', $paymentId);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return is_array($row) && isset($row['receipt_number']) ? (string) $row['receipt_number'] : '';
}
