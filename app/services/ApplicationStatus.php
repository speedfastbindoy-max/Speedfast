<?php
// app/services/ApplicationStatus.php - Presentation helpers for application,
// service, and notification states.

final class ApplicationStatus
{
    public static function application(string $status): array
    {
        return match ($status) {
            'Pending' => [
                'key' => 'pending',
                'label' => 'Pending approval',
                'chip' => 'warning',
                'message' => 'Your subscription application is currently being reviewed by our administration team.',
            ],
            'Under Review' => [
                'key' => 'under_review',
                'label' => 'Under review',
                'chip' => 'primary',
                'message' => 'Our administration team is reviewing the details of your application.',
            ],
            'Approved' => [
                'key' => 'approved',
                'label' => 'Approved',
                'chip' => 'success',
                'message' => 'Your subscription application has been approved. Service activation is handled separately after installation.',
            ],
            'Rejected' => [
                'key' => 'rejected',
                'label' => 'Not approved',
                'chip' => 'danger',
                'message' => 'Your application was not approved. Please review the administrator remarks below.',
            ],
            default => [
                'key' => 'unknown',
                'label' => 'Status unavailable',
                'chip' => 'neutral',
                'message' => 'The status of this application is not available right now.',
            ],
        };
    }

    public static function service(string $status): array
    {
        return match ($status) {
            'Pending' => ['label' => 'Pending activation', 'chip' => 'warning'],
            'Active' => ['label' => 'Service active', 'chip' => 'success'],
            'Rejected' => ['label' => 'Service not activated', 'chip' => 'danger'],
            'Inactive' => ['label' => 'Service inactive', 'chip' => 'neutral'],
            default => ['label' => 'Unknown', 'chip' => 'neutral'],
        };
    }

    public static function notification(string $status): array
    {
        return match ($status) {
            'pending' => ['label' => 'Queued', 'chip' => 'warning'],
            'sending' => ['label' => 'Sending', 'chip' => 'primary'],
            'sent' => ['label' => 'Sent', 'chip' => 'success'],
            'simulated' => ['label' => 'Simulated (not delivered)', 'chip' => 'primary'],
            'failed' => ['label' => 'Failed', 'chip' => 'danger'],
            'skipped' => ['label' => 'Skipped', 'chip' => 'neutral'],
            default => ['label' => 'Unknown', 'chip' => 'neutral'],
        };
    }

    public static function event(string $event): string
    {
        return $event === 'rejected' ? 'Rejection notice' : 'Approval notice';
    }

    public static function date(?string $value, string $format = 'M d, Y'): string
    {
        if ($value === null || trim($value) === '') {
            return '—';
        }
        $timestamp = strtotime($value);
        return $timestamp === false ? '—' : date($format, $timestamp);
    }

    public static function dateTime(?string $value): string
    {
        return self::date($value, 'M d, Y g:i A');
    }

    public static function money(float|int|string|null $amount): string
    {
        return '₱' . number_format((float) $amount, 2);
    }

    public static function maskEmail(string $email): string
    {
        if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $email === '' ? '—' : '***';
        }
        [$local, $domain] = explode('@', $email, 2);
        $visible = substr($local, 0, 1);
        return $visible . str_repeat('•', max(2, strlen($local) - 1)) . '@' . $domain;
    }

    public static function maskPhone(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';
        if (strlen($digits) < 6) {
            return $phone === '' ? '—' : '***';
        }
        return substr($digits, 0, 4) . str_repeat('•', max(2, strlen($digits) - 6)) . substr($digits, -2);
    }

    public static function notificationRetryable(array $notification): bool
    {
        $status = (string) ($notification['status'] ?? '');
        if (in_array($status, ['pending', 'failed'], true)) {
            return true;
        }
        if ($status === 'sending') {
            $lastAttempt = strtotime((string) ($notification['last_attempt_at'] ?? ''));
            return $lastAttempt !== false && $lastAttempt < time() - 600;
        }
        return false;
    }
}
