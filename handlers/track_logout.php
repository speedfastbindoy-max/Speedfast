<?php
// handlers/track_logout.php - End the read-only customer tracking session.

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
require_once __DIR__ . '/../config/helpers.php';
require_once __DIR__ . '/../config/csrf.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    redirect('/SPEEDFAST/index.php?page=track');
}
if (!validate_csrf_token(post_string('csrf_token'))) {
    $_SESSION['track_error'] = 'Your session expired. Please try again.';
    redirect('/SPEEDFAST/index.php?page=track');
}

unset($_SESSION['customer_portal'], $_SESSION['track_success']);
$_SESSION['track_notice'] = 'You have been signed out of application tracking.';
redirect('/SPEEDFAST/index.php?page=track');
