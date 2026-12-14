<?php
// handlers/application_notification_retry.php - Admin-only retry for a failed
// or queued notification. Never changes the application decision.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../app/services/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/SPEEDFAST/modules/notifications/index.php');
}
if (!is_logged_in() || !is_admin()) {
    http_response_code(403);
    exit('Admin access required.');
}

$notificationId = filter_input(INPUT_POST, 'notification_id', FILTER_VALIDATE_INT) ?: 0;
$accountId = filter_input(INPUT_POST, 'account_id', FILTER_VALIDATE_INT) ?: 0;
$returnTo = post_string('return_to');
$redirect = $returnTo === 'application' && $accountId > 0
    ? '/SPEEDFAST/modules/accounts/application_view.php?id=' . $accountId . '#notifications'
    : '/SPEEDFAST/modules/notifications/index.php';

if (!validate_csrf_token(post_string('csrf_token'))) {
    $_SESSION['notification_flash'] = [
        'type' => 'error',
        'message' => 'Security token expired. Refresh the page and try again.',
    ];
    redirect($redirect);
}
if ($notificationId < 1) {
    $_SESSION['notification_flash'] = [
        'type' => 'error',
        'message' => 'Invalid notification record.',
    ];
    redirect($redirect);
}

try {
    $service = new NotificationService($conn);
    $result = $service->dispatch($notificationId);
    if ($result['success']) {
        $_SESSION['notification_flash'] = [
            'type' => 'success',
            'message' => ucfirst($result['channel']) . ': ' . $result['message'],
        ];
    } else {
        $_SESSION['notification_flash'] = [
            'type' => 'error',
            'message' => ucfirst($result['channel']) . ': ' . $result['message']
                . ($result['error'] !== null ? ' ' . $result['error'] : ''),
        ];
    }
} catch (Throwable $e) {
    error_log('[SPEEDFAST notification retry] ' . $e->getMessage());
    $_SESSION['notification_flash'] = [
        'type' => 'error',
        'message' => 'The notification retry could not be started. Review the server log for details.',
    ];
}

redirect($redirect);
