<?php
// handlers/application_decision.php - Admin-only approval, rejection, and
// under-review decisions. Notifications are queued with the decision and
// delivered after the decision transaction commits.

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
if (!validate_csrf_token(post_string('csrf_token'))) {
    $_SESSION['application_flash'] = [
        'type' => 'error',
        'message' => 'Security token expired. Refresh the page and try again.',
        'notifications' => [],
    ];
    redirect($fallback);
}

$accountId = filter_input(INPUT_POST, 'account_id', FILTER_VALIDATE_INT) ?: 0;
$decision = post_string('decision');
$remarks = post_string('remarks');
$rejectionReason = post_string('rejection_reason');

try {
    $notifications = new NotificationService($conn);
    $service = new SubscriptionApplicationService($conn, $notifications);
    $result = $service->decide(
        (int) $accountId,
        (int) $_SESSION['user_id'],
        $decision,
        $remarks,
        $rejectionReason
    );

    $reference = (string) ($result['application']['account_number'] ?? ('#' . $accountId));
    if ($result['event'] === 'approved') {
        $message = 'Application ' . $reference . ' approved. The service remains pending until installation is completed.';
    } elseif ($result['event'] === 'rejected') {
        $message = 'Application ' . $reference . ' rejected. The customer can review the reason through application tracking.';
    } else {
        $message = 'Application ' . $reference . ' is now marked under review.';
    }

    $_SESSION['application_flash'] = [
        'type' => 'success',
        'message' => $message,
        'notifications' => $result['notifications'],
    ];
} catch (DomainException $e) {
    $_SESSION['application_flash'] = [
        'type' => 'error',
        'message' => $e->getMessage(),
        'notifications' => [],
    ];
} catch (Throwable $e) {
    error_log('[SPEEDFAST application decision] ' . $e->getMessage());
    $_SESSION['application_flash'] = [
        'type' => 'error',
        'message' => 'The application could not be updated. Please try again or contact the system administrator.',
        'notifications' => [],
    ];
}

redirect('/SPEEDFAST/modules/accounts/application_view.php?id=' . (int) $accountId);
