<?php
// handlers/track_access.php - Verify an application reference plus the
// registered email address, then open a read-only customer tracking session.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/csrf.php';
require_once __DIR__ . '/../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/SPEEDFAST/index.php?page=track');
}

$reference = strtoupper(post_string('reference'));
$email = strtolower(post_string('email'));

if (!validate_csrf_token(post_string('csrf_token'))) {
    $_SESSION['track_error'] = 'Your session expired. Please refresh the page and try again.';
    redirect('/SPEEDFAST/index.php?page=track');
}

$attempts = $_SESSION['track_attempts'] ?? [];
if (!is_array($attempts)) {
    $attempts = [];
}
$now = time();
$attempts = array_values(array_filter($attempts, static fn($timestamp): bool => is_int($timestamp) && $timestamp > $now - 600));
if (count($attempts) >= 8) {
    $_SESSION['track_error'] = 'Too many verification attempts. Please wait a few minutes before trying again.';
    redirect('/SPEEDFAST/index.php?page=track');
}
$attempts[] = $now;
$_SESSION['track_attempts'] = $attempts;

if ($reference === '' || $email === '' || !filter_var($email, FILTER_VALIDATE_EMAIL)) {
    $_SESSION['track_error'] = 'Please enter a valid application reference and email address.';
    redirect('/SPEEDFAST/index.php?page=track&reference=' . rawurlencode($reference));
}

try {
    $stmt = $conn->prepare(
        'SELECT a.account_id, a.customer_id
         FROM accounts a
         INNER JOIN customers c ON c.customer_id = a.customer_id
         WHERE a.account_number = ? AND LOWER(c.email) = ?
         LIMIT 1'
    );
    $stmt->bind_param('ss', $reference, $email);
    $stmt->execute();
    $match = $stmt->get_result()->fetch_assoc();
    $stmt->close();

    if (!$match) {
        usleep(250000);
        $_SESSION['track_error'] = 'We could not match that application reference and email address. Please check the details on your application and try again.';
        redirect('/SPEEDFAST/index.php?page=track&reference=' . rawurlencode($reference));
    }

    session_regenerate_id(true);
    $_SESSION['customer_portal'] = [
        'customer_id' => (int) $match['customer_id'],
        'account_id' => (int) $match['account_id'],
        'reference' => $reference,
        'verified_at' => time(),
        'last_seen' => time(),
    ];
    unset($_SESSION['track_attempts'], $_SESSION['track_error']);
    $_SESSION['track_success'] = 'Application access verified. You can now view the status of your application.';

    redirect('/SPEEDFAST/index.php?page=track');
} catch (Throwable $e) {
    error_log('[SPEEDFAST tracking access] ' . $e->getMessage());
    $_SESSION['track_error'] = 'Application tracking is temporarily unavailable. Please try again later.';
    redirect('/SPEEDFAST/index.php?page=track');
}
