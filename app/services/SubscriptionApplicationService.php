<?php
// app/services/SubscriptionApplicationService.php - Transaction-safe admin
// workflow for application decisions and service activation.

require_once __DIR__ . '/NotificationService.php';

final class SubscriptionApplicationService
{
    private mysqli $conn;
    private NotificationService $notifications;

    public function __construct(mysqli $conn, NotificationService $notifications)
    {
        $this->conn = $conn;
        $this->notifications = $notifications;
    }

    /**
     * @return array{application:array<string,mixed>,event:string,notifications:array<int,array<string,mixed>>}
     */
    public function decide(int $accountId, int $adminId, string $decision, string $remarks, string $rejectionReason): array
    {
        $decision = strtolower(trim($decision));
        if (!in_array($decision, ['approve', 'reject', 'review'], true)) {
            throw new DomainException('Unknown application action.');
        }
        if ($accountId < 1) {
            throw new DomainException('Invalid application reference.');
        }
        if ($adminId < 1) {
            throw new DomainException('A valid administrator is required.');
        }

        $remarks = trim($remarks);
        $rejectionReason = trim($rejectionReason);
        if ($this->length($remarks) > 2000) {
            throw new DomainException('Remarks must not exceed 2,000 characters.');
        }
        if ($decision === 'reject') {
            if ($this->length($rejectionReason) < 10) {
                throw new DomainException('A rejection reason of at least 10 characters is required.');
            }
            if ($this->length($rejectionReason) > 2000) {
                throw new DomainException('The rejection reason must not exceed 2,000 characters.');
            }
        } else {
            $rejectionReason = '';
        }

        $this->conn->begin_transaction();
        try {
            $application = $this->lockApplication($accountId);
            if (!$application) {
                throw new DomainException('Application not found.');
            }

            $applicationStatus = (string) $application['application_status'];
            $serviceStatus = (string) $application['status'];
            if (in_array($applicationStatus, ['Approved', 'Rejected'], true)) {
                $when = $application['reviewed_at'] ? ' on ' . date('M d, Y g:i A', strtotime((string) $application['reviewed_at'])) : '';
                throw new DomainException('This application was already ' . strtolower($applicationStatus) . $when . '. Duplicate decisions are not allowed.');
            }
            if ($serviceStatus !== 'Pending') {
                throw new DomainException('Only applications with a pending service record can be reviewed.');
            }

            if ($decision === 'review') {
                if ($applicationStatus !== 'Pending') {
                    throw new DomainException('This application is already marked under review.');
                }
                $stmt = $this->conn->prepare(
                    "UPDATE accounts SET application_status = 'Under Review'
                     WHERE account_id = ? AND application_status = 'Pending' AND status = 'Pending'"
                );
                $stmt->bind_param('i', $accountId);
                $stmt->execute();
                if ($stmt->affected_rows !== 1) {
                    $stmt->close();
                    throw new DomainException('The application could not be marked under review.');
                }
                $stmt->close();
                $this->audit($adminId, 'MARK_UNDER_REVIEW', 'Application ' . $application['account_number'] . ' marked under review.');
                $this->conn->commit();

                $application['application_status'] = 'Under Review';
                return ['application' => $application, 'event' => 'review', 'notifications' => []];
            }

            $isApprove = $decision === 'approve';
            $newApplicationStatus = $isApprove ? 'Approved' : 'Rejected';
            $newServiceStatus = $isApprove ? 'Pending' : 'Rejected';
            $safeRemarks = $remarks !== '' ? $remarks : null;
            $safeReason = $isApprove ? null : $rejectionReason;

            $stmt = $this->conn->prepare(
                "UPDATE accounts
                 SET application_status = ?, status = ?, reviewed_by = ?, reviewed_at = NOW(),
                     decision_remarks = ?, rejection_reason = ?
                 WHERE account_id = ? AND application_status IN ('Pending','Under Review') AND status = 'Pending'"
            );
            $stmt->bind_param(
                'ssissi',
                $newApplicationStatus,
                $newServiceStatus,
                $adminId,
                $safeRemarks,
                $safeReason,
                $accountId
            );
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                $stmt->close();
                throw new DomainException('The application was already processed. Refresh the list and try again.');
            }
            $stmt->close();

            $application['application_status'] = $newApplicationStatus;
            $application['status'] = $newServiceStatus;
            $application['reviewed_by'] = $adminId;
            $application['reviewed_at'] = date('Y-m-d H:i:s');
            $application['decision_remarks'] = $safeRemarks;
            $application['rejection_reason'] = $safeReason;

            $event = $isApprove ? 'approved' : 'rejected';
            $this->audit(
                $adminId,
                $isApprove ? 'APPROVE_APPLICATION' : 'REJECT_APPLICATION',
                'Application ' . $application['account_number'] . ' ' . $event . '.'
                    . ($safeRemarks !== null ? ' Remarks: ' . $safeRemarks : '')
                    . ($safeReason !== null ? ' Reason: ' . $safeReason : '')
            );

            $queued = $this->notifications->queueDecision($application, $event, $safeRemarks, $safeReason);
            $this->conn->commit();
        } catch (Throwable $e) {
            try {
                $this->conn->rollback();
            } catch (Throwable $ignored) {
            }
            throw $e;
        }

        $results = [];
        foreach ($queued as $channel => $notificationId) {
            if ($notificationId < 1) {
                continue;
            }
            try {
                $results[] = $this->notifications->dispatch($notificationId);
            } catch (Throwable $e) {
                error_log('[SPEEDFAST notification dispatch] ' . $e->getMessage());
                $results[] = [
                    'success' => false,
                    'status' => 'failed',
                    'channel' => $channel,
                    'message' => 'Notification delivery could not be started.',
                    'error' => 'Review the server log for details.',
                ];
            }
        }

        return ['application' => $application, 'event' => $event, 'notifications' => $results];
    }

    /**
     * Activate an approved application after installation is complete.
     *
     * @return array<string,mixed>
     */
    public function activate(int $accountId, int $adminId): array
    {
        if ($accountId < 1 || $adminId < 1) {
            throw new DomainException('Invalid activation request.');
        }

        $this->conn->begin_transaction();
        try {
            $application = $this->lockApplication($accountId);
            if (!$application) {
                throw new DomainException('Application not found.');
            }
            if ($application['application_status'] !== 'Approved') {
                throw new DomainException('Only approved applications can be activated.');
            }
            if ($application['status'] === 'Active') {
                throw new DomainException('This service is already active.');
            }
            if ($application['status'] !== 'Pending') {
                throw new DomainException('This service cannot be activated from its current state.');
            }

            $stmt = $this->conn->prepare(
                "UPDATE accounts
                 SET status = 'Active', activated_at = NOW(), start_date = CURDATE()
                 WHERE account_id = ? AND application_status = 'Approved' AND status = 'Pending'"
            );
            $stmt->bind_param('i', $accountId);
            $stmt->execute();
            if ($stmt->affected_rows !== 1) {
                $stmt->close();
                throw new DomainException('The service could not be activated. Refresh and try again.');
            }
            $stmt->close();

            $this->audit(
                $adminId,
                'ACTIVATE_SERVICE',
                'Service activated for application ' . $application['account_number'] . ' after installation completion.'
            );
            $this->conn->commit();

            $application['status'] = 'Active';
            $application['activated_at'] = date('Y-m-d H:i:s');
            $application['start_date'] = date('Y-m-d');
            return $application;
        } catch (Throwable $e) {
            try {
                $this->conn->rollback();
            } catch (Throwable $ignored) {
            }
            throw $e;
        }
    }

    /**
     * @return array<string,mixed>|null
     */
    public function findApplication(int $accountId): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT a.*, c.full_name, c.email, c.contact_no, c.address, c.birthdate,
                    c.status AS customer_status, s.service_name, s.monthly_rate, s.description,
                    u.username AS reviewer_username
             FROM accounts a
             JOIN customers c ON a.customer_id = c.customer_id
             JOIN services s ON a.service_id = s.service_id
             LEFT JOIN users u ON u.user_id = a.reviewed_by
             WHERE a.account_id = ? LIMIT 1'
        );
        $stmt->bind_param('i', $accountId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    /**
     * @return array<string,mixed>|null
     */
    private function lockApplication(int $accountId): ?array
    {
        $stmt = $this->conn->prepare(
            'SELECT a.*, c.full_name, c.email, c.contact_no, c.address,
                    s.service_name, s.monthly_rate
             FROM accounts a
             JOIN customers c ON a.customer_id = c.customer_id
             JOIN services s ON a.service_id = s.service_id
             WHERE a.account_id = ? LIMIT 1 FOR UPDATE'
        );
        $stmt->bind_param('i', $accountId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    private function audit(int $adminId, string $action, string $details): void
    {
        $details = $this->length($details) > 5000 ? $this->substr($details, 0, 5000) : $details;
        $stmt = $this->conn->prepare(
            'INSERT INTO audit_log (user_id, action, details) VALUES (?, ?, ?)'
        );
        $stmt->bind_param('iss', $adminId, $action, $details);
        $stmt->execute();
        $stmt->close();
    }

    private function length(string $value): int
    {
        return function_exists('mb_strlen') ? mb_strlen($value) : strlen($value);
    }

    private function substr(string $value, int $start, int $length): string
    {
        return function_exists('mb_substr') ? mb_substr($value, $start, $length) : substr($value, $start, $length);
    }
}
