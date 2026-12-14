<?php
// app/services/NotificationService.php - Durable notification ledger for
// application decisions. Records are queued inside the approval transaction,
// then delivered independently so mail failures never undo a decision.

require_once __DIR__ . '/ApplicationStatus.php';
require_once __DIR__ . '/MailService.php';
require_once __DIR__ . '/SmsService.php';

final class NotificationService
{
    private mysqli $conn;
    private array $brand;
    private array $mailConfig;
    private array $smsConfig;
    private SmsService $sms;

    public function __construct(mysqli $conn)
    {
        $this->conn = $conn;
        $this->brand = require __DIR__ . '/../config/brand.php';
        $this->mailConfig = require __DIR__ . '/../config/mail.php';
        $this->smsConfig = require __DIR__ . '/../config/sms.php';
        $this->sms = new SmsService($this->smsConfig);
    }

    /**
     * Queue the email and SMS records for a decision. This runs inside the
     * approval/rejection transaction. Existing rows are never overwritten.
     *
     * @param array<string,mixed> $application
     * @return array<string,int>
     */
    public function queueDecision(array $application, string $eventType, ?string $remarks, ?string $rejectionReason): array
    {
        $eventType = $eventType === 'rejected' ? 'rejected' : 'approved';
        $reference = (string) ($application['account_number'] ?? '');
        $trackingUrl = $this->trackingUrl($reference);
        $variables = [
            'brand' => $this->brand,
            'reference' => $reference,
            'customer_name' => (string) ($application['full_name'] ?? ''),
            'plan_name' => (string) ($application['service_name'] ?? ''),
            'monthly_rate' => (float) ($application['monthly_rate'] ?? 0),
            'decision_date' => (string) ($application['reviewed_at'] ?? date('Y-m-d H:i:s')),
            'remarks' => trim((string) $remarks),
            'rejection_reason' => trim((string) $rejectionReason),
            'tracking_url' => $trackingUrl,
        ];

        if ($eventType === 'approved') {
            $subject = 'SPEEDFAST application ' . $reference . ' approved';
            $html = $this->render('application_approved.php', $variables);
            $altBody = $this->renderText($variables, true);
            $smsBody = $this->composeSms($variables, true);
        } else {
            $subject = 'SPEEDFAST application update: ' . $reference . ' was not approved';
            $html = $this->render('application_rejected.php', $variables);
            $altBody = $this->renderText($variables, false);
            $smsBody = $this->composeSms($variables, false);
        }

        $ids = [];
        $emailRecipient = trim((string) ($application['email'] ?? ''));
        $smsRecipient = trim((string) ($application['contact_no'] ?? ''));

        $ids['email'] = $this->insertIfMissing(
            (int) $application['account_id'],
            $eventType,
            'email',
            $emailRecipient,
            'gmail_smtp',
            $subject,
            $html,
            $altBody
        );
        $ids['sms'] = $this->insertIfMissing(
            (int) $application['account_id'],
            $eventType,
            'sms',
            $smsRecipient,
            $this->sms->providerName(),
            'SPEEDFAST application ' . $reference,
            $smsBody,
            null
        );

        return $ids;
    }

    /**
     * Attempt delivery for a queued notification. Safe to call on pending,
     * failed, or stale sending rows. Sent/simulated messages are never resent.
     *
     * @return array{success:bool,status:string,channel:string,message:string,error:?string}
     */
    public function dispatch(int $notificationId): array
    {
        $notification = $this->find($notificationId);
        if (!$notification) {
            return $this->result(false, 'failed', '', 'Notification record not found.', 'Notification record not found.');
        }

        $channel = (string) $notification['channel'];
        $status = (string) $notification['status'];
        if (in_array($status, ['sent', 'simulated'], true)) {
            return $this->result(
                false,
                $status,
                $channel,
                'This notification was already delivered. It will not be sent again.',
                null
            );
        }

        $claimed = $this->claim($notificationId);
        if (!$claimed) {
            $current = $this->find($notificationId);
            $currentStatus = (string) ($current['status'] ?? '');
            $message = $currentStatus === 'sending'
                ? 'Delivery is already in progress for this notification.'
                : 'This notification is not in a retryable state.';
            return $this->result(false, $currentStatus ?: 'failed', $channel, $message, null);
        }

        $notification = $this->find($notificationId);
        if (!$notification) {
            return $this->result(false, 'failed', $channel, 'Notification record disappeared during delivery.', null);
        }

        try {
            if ($channel === 'email') {
                $result = (new MailService($this->mailConfig))->send(
                    (string) $notification['recipient'],
                    (string) ($notification['subject'] ?? 'SPEEDFAST application update'),
                    (string) ($notification['body'] ?? ''),
                    (string) ($notification['alt_body'] ?? '')
                );
                $successStatus = 'sent';
            } else {
                $result = $this->sms->send(
                    (string) $notification['recipient'],
                    (string) ($notification['body'] ?? '')
                );
                $successStatus = !empty($result['simulated']) ? 'simulated' : 'sent';
            }
        } catch (Throwable $e) {
            error_log('[SPEEDFAST notification ' . $notificationId . '] ' . $e->getMessage());
            $result = [
                'success' => false,
                'provider' => $channel === 'email' ? 'gmail_smtp' : $this->sms->providerName(),
                'provider_message_id' => null,
                'error' => 'Delivery failed unexpectedly. Review the server log for details.',
            ];
        }

        if (!empty($result['success'])) {
            $stmt = $this->conn->prepare(
                "UPDATE application_notifications
                 SET status = ?, provider = ?, provider_message_id = ?, error_message = NULL,
                     sent_at = NOW()
                 WHERE notification_id = ?"
            );
            $provider = (string) ($result['provider'] ?? '');
            $messageId = $result['provider_message_id'] !== null ? (string) $result['provider_message_id'] : null;
            $stmt->bind_param('sssi', $successStatus, $provider, $messageId, $notificationId);
            $stmt->execute();
            $stmt->close();

            $message = $successStatus === 'simulated'
                ? 'SMS simulation generated. It is stored locally and was not delivered to a mobile network.'
                : 'Notification delivered successfully.';

            return $this->result(true, $successStatus, $channel, $message, null);
        }

        $error = trim((string) ($result['error'] ?? 'Delivery failed.'));
        if ($error === '') {
            $error = 'Delivery failed without a provider response.';
        }
        $this->markFailed($notificationId, $error, (string) ($result['provider'] ?? ''));

        return $this->result(false, 'failed', $channel, 'Notification could not be delivered.', $error);
    }

    /**
     * @return array<string,mixed>|null
     */
    public function find(int $notificationId): ?array
    {
        $stmt = $this->conn->prepare('SELECT * FROM application_notifications WHERE notification_id = ? LIMIT 1');
        $stmt->bind_param('i', $notificationId);
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        $stmt->close();
        return $row ?: null;
    }

    /**
     * @return list<array<string,mixed>>
     */
    public function forAccount(int $accountId): array
    {
        $stmt = $this->conn->prepare(
            'SELECT * FROM application_notifications WHERE account_id = ? ORDER BY notification_id ASC'
        );
        $stmt->bind_param('i', $accountId);
        $stmt->execute();
        $result = $stmt->get_result();
        $rows = [];
        while ($row = $result->fetch_assoc()) {
            $rows[] = $row;
        }
        $stmt->close();
        return $rows;
    }

    public function trackingUrl(string $reference): string
    {
        $base = rtrim((string) ($this->brand['app_url'] ?? ''), '/');
        return $base . '/index.php?page=track&reference=' . rawurlencode($reference);
    }

    private function insertIfMissing(
        int $accountId,
        string $eventType,
        string $channel,
        string $recipient,
        string $provider,
        string $subject,
        string $body,
        ?string $altBody
    ): int {
        $stmt = $this->conn->prepare(
            "INSERT INTO application_notifications
                (account_id, event_type, channel, recipient, provider, subject, body, alt_body, status)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')
             ON DUPLICATE KEY UPDATE notification_id = notification_id"
        );
        $stmt->bind_param(
            'isssssss',
            $accountId,
            $eventType,
            $channel,
            $recipient,
            $provider,
            $subject,
            $body,
            $altBody
        );
        $stmt->execute();
        $inserted = $stmt->affected_rows === 1;
        $id = $inserted ? (int) $this->conn->insert_id : 0;
        $stmt->close();

        if ($id > 0) {
            return $id;
        }

        $find = $this->conn->prepare(
            'SELECT notification_id FROM application_notifications
             WHERE account_id = ? AND event_type = ? AND channel = ? LIMIT 1'
        );
        $find->bind_param('iss', $accountId, $eventType, $channel);
        $find->execute();
        $existing = $find->get_result()->fetch_assoc();
        $find->close();
        return (int) ($existing['notification_id'] ?? 0);
    }

    private function claim(int $notificationId): bool
    {
        $stmt = $this->conn->prepare(
            "UPDATE application_notifications
             SET status = 'sending', attempt_count = attempt_count + 1,
                 last_attempt_at = NOW(), error_message = NULL
             WHERE notification_id = ?
               AND (
                    status IN ('pending','failed')
                    OR (status = 'sending' AND (last_attempt_at IS NULL OR last_attempt_at < DATE_SUB(NOW(), INTERVAL 10 MINUTE)))
               )"
        );
        $stmt->bind_param('i', $notificationId);
        $stmt->execute();
        $claimed = $stmt->affected_rows === 1;
        $stmt->close();
        return $claimed;
    }

    private function markFailed(int $notificationId, string $error, string $provider): void
    {
        $error = function_exists('mb_substr') ? mb_substr($error, 0, 950) : substr($error, 0, 950);
        $stmt = $this->conn->prepare(
            "UPDATE application_notifications
             SET status = 'failed', provider = ?, error_message = ?
             WHERE notification_id = ?"
        );
        $stmt->bind_param('ssi', $provider, $error, $notificationId);
        $stmt->execute();
        $stmt->close();
    }

    /**
     * @param array<string,mixed> $variables
     */
    private function render(string $template, array $variables): string
    {
        $templatePath = __DIR__ . '/../templates/emails/' . $template;
        if (!is_file($templatePath)) {
            throw new RuntimeException('Missing email template: ' . $template);
        }
        $emailContent = (static function (string $path, array $data): string {
            extract($data, EXTR_SKIP);
            ob_start();
            include $path;
            return (string) ob_get_clean();
        })($templatePath, $variables);

        $emailTitle = $variables['brand']['name'] . ' application update';
        $preheader = $template === 'application_approved.php'
            ? 'Your SPEEDFAST application ' . $variables['reference'] . ' has been approved.'
            : 'An update is available for your SPEEDFAST application ' . $variables['reference'] . '.';

        return (static function (string $path, array $data): string {
            extract($data, EXTR_SKIP);
            ob_start();
            include $path;
            return (string) ob_get_clean();
        })(__DIR__ . '/../templates/emails/layout.php', [
            'brand' => $variables['brand'],
            'emailTitle' => $emailTitle,
            'preheader' => $preheader,
            'emailContent' => $emailContent,
        ]);
    }

    /**
     * @param array<string,mixed> $variables
     */
    private function renderText(array $variables, bool $approved): string
    {
        $lines = [
            $variables['brand']['name'] . ' - Application update',
            '',
            'Hello ' . $variables['customer_name'] . ',',
            '',
        ];
        if ($approved) {
            $lines[] = 'Your subscription application has been APPROVED.';
            $lines[] = 'Approval is not the same as an active internet service. Please wait for installation scheduling and final activation.';
        } else {
            $lines[] = 'Your subscription application was NOT APPROVED.';
            if ($variables['rejection_reason'] !== '') {
                $lines[] = 'Reason: ' . $variables['rejection_reason'];
            }
        }
        $lines[] = '';
        $lines[] = 'Application reference: ' . $variables['reference'];
        $lines[] = 'Plan: ' . $variables['plan_name'] . ' (PHP ' . number_format((float) $variables['monthly_rate'], 2) . ' / month)';
        $lines[] = 'Decision date: ' . date('M d, Y g:i A', strtotime($variables['decision_date']));
        if ($variables['remarks'] !== '') {
            $lines[] = 'Administrator remarks: ' . $variables['remarks'];
        }
        $lines[] = '';
        $lines[] = 'Track your application: ' . $variables['tracking_url'];
        $lines[] = '';
        $lines[] = 'Support: ' . $variables['brand']['support_email'] . ' | ' . $variables['brand']['support_phone'];
        $lines[] = $variables['brand']['office_hours'];
        $lines[] = '';
        $lines[] = 'This is an automated message from ' . $variables['brand']['name'] . '. Please do not reply to this email.';
        return implode("\n", $lines);
    }

    /**
     * @param array<string,mixed> $variables
     */
    private function composeSms(array $variables, bool $approved): string
    {
        $firstName = trim(explode(' ', $variables['customer_name'])[0] ?? '');
        $first = $firstName !== '' ? ' ' . $firstName : '';
        if ($approved) {
            $message = 'SPEEDFAST: Hi' . $first . ', application ' . $variables['reference']
                . ' for ' . $variables['plan_name'] . ' is APPROVED. This is not yet an active service. '
                . 'Wait for installation/activation. Details: ' . $variables['tracking_url']
                . ' Support: ' . $variables['brand']['support_phone'];
        } else {
            $reason = $variables['rejection_reason'] !== ''
                ? ' Reason: ' . $variables['rejection_reason']
                : '';
            $message = 'SPEEDFAST: Hi' . $first . ', application ' . $variables['reference']
                . ' was NOT APPROVED.' . $reason . ' Details: ' . $variables['tracking_url']
                . ' Support: ' . $variables['brand']['support_phone'];
        }
        return $message;
    }

    /**
     * @return array{success:bool,status:string,channel:string,message:string,error:?string}
     */
    private function result(bool $success, string $status, string $channel, string $message, ?string $error): array
    {
        return [
            'success' => $success,
            'status' => $status,
            'channel' => $channel,
            'message' => $message,
            'error' => $error,
        ];
    }
}
