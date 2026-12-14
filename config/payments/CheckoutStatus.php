<?php
/**
 * Shared online-checkout status vocabulary.
 *
 * Internal statuses are stored in online_checkouts.status. The public
 * projection intentionally hides provider and reconciliation details.
 */

/**
 * @return array<string, array{label:string, heading:string, tone:string, state:string, message:string, terminal:bool}>
 */
function sf_checkout_status_map(): array
{
    return [
        'pending' => [
            'label' => 'Pending',
            'heading' => 'Payment is being confirmed',
            'tone' => 'primary',
            'state' => 'pending',
            'message' => 'We are waiting for the payment provider to confirm this payment. If you just paid, this page will update automatically.',
            'terminal' => false,
        ],
        'paid' => [
            'label' => 'Paid',
            'heading' => 'Payment confirmed',
            'tone' => 'success',
            'state' => 'paid',
            'message' => 'Your payment has been confirmed. Please keep the receipt for your records.',
            'terminal' => true,
        ],
        'failed' => [
            'label' => 'Failed',
            'heading' => 'Payment not completed',
            'tone' => 'danger',
            'state' => 'failed',
            'message' => 'The payment was not completed. Please contact SpeedFast for a new payment link.',
            'terminal' => true,
        ],
        'expired' => [
            'label' => 'Expired',
            'heading' => 'Payment link expired',
            'tone' => 'neutral',
            'state' => 'expired',
            'message' => 'This payment link has expired. Please contact SpeedFast for a new one.',
            'terminal' => true,
        ],
        'cancelled' => [
            'label' => 'Cancelled',
            'heading' => 'Payment link cancelled',
            'tone' => 'neutral',
            'state' => 'cancelled',
            'message' => 'This payment link was cancelled. Please contact SpeedFast if you still need to pay.',
            'terminal' => true,
        ],
        'review' => [
            'label' => 'Needs review',
            'heading' => 'Payment under review',
            'tone' => 'warning',
            'state' => 'review',
            'message' => 'We received a payment for this link and are reviewing it. Please contact SpeedFast if you need help.',
            'terminal' => false,
        ],
    ];
}

/**
 * @return array{label:string, heading:string, tone:string, state:string, message:string, terminal:bool}
 */
function sf_checkout_status_meta(string $status): array
{
    $status = strtolower(trim($status));
    $map = sf_checkout_status_map();

    return $map[$status] ?? [
        'label' => 'Unknown',
        'heading' => 'Payment status unavailable',
        'tone' => 'neutral',
        'state' => 'unknown',
        'message' => 'We could not find a payment status for this link. Please contact SpeedFast.',
        'terminal' => true,
    ];
}

/**
 * @return array<string, mixed>|null
 */
function sf_checkout_find_by_reference(mysqli $conn, string $reference): ?array
{
    $reference = trim($reference);
    if ($reference === '' || strlen($reference) > 64) {
        return null;
    }

    $stmt = $conn->prepare('SELECT * FROM online_checkouts WHERE reference_no = ? LIMIT 1');
    $stmt->bind_param('s', $reference);
    $stmt->execute();
    $row = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    return $row ?: null;
}
