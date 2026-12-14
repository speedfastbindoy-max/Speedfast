<?php
// handlers/application_activate.php - Admin-only service activation after
// installation is complete. Approval alone never activates the service.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/db.php';
require_once __DIR__ . '/../app/services/bootstrap.php';

$fallback = '/SPEEDFAST/modules/accounts/applications.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect($fallback);
}
if (!is_logged_in() || !is_admin()) {
    http_response_code(403);
    exit('Admin access required.');
}

$accountId = filter_input(INPUT_POST, 'account_id', FILTER_VALIDATE_INT) ?: 0;

if (!validate_csrf_token(post_string('csrf_token'))) {
    $_SESSION['application_flash'] = [
        'type' => 'error',
        'message' => 'Security token expired. Refresh the page and try again.',
        'notifications' => [],
    ];
    redirect('/SPEEDFAST/modules/accounts/application_view.php?id=' . (int) $accountId);
}

try {
    $notifications = new NotificationService($conn);
    $service = new SubscriptionApplicationService($conn, $notifications);
    $application = $service->activate((int) $accountId, (int) $_SESSION['user_id']);

    $_SESSION['application_flash'] = [
        'type' => 'success',
        'message' => 'Service activated for ' . (string) ($application['account_number'] ?? ('#' . $accountId))
            . '. The customer is now an active subscriber and may enter the billing cycle.',
        'notifications' => [],
    ];
} catch (DomainException $e) {
    $_SESSION['application_flash'] = [
        'type' => 'error',
        'message' => $e->getMessage(),
        'notifications' => [],
    ];
} catch (Throwable $e) {
    error_log('[SPEEDFAST application activation] ' . $e->getMessage());
    $_SESSION['application_flash'] = [
        'type' => 'error',
        'message' => 'The service could not be activated. Please try again or contact the system administrator.',
        'notifications' => [],
    ];
}

redirect('/SPEEDFAST/modules/accounts/application_view.php?id=' . (int) $accountId);
