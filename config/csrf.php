<?php
// config/csrf.php - Central CSRF token helper for RaySirPay / SPEEDFAST
if (session_status() === PHP_SESSION_NONE) session_start();

if (empty($_SESSION['csrf_token'])) {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
}

/**
 * Get the current CSRF token
 *
 * @return string The valid CSRF token
 */
function get_csrf_token(): string {
    return $_SESSION['csrf_token'] ?? bin2hex(random_bytes(32));
}

/**
 * Output a hidden CSRF token form field.
 *
 * @return string HTML for hidden CSRF input field
 */
function csrf_field(): string {
    return '<input type="hidden" name="csrf_token" value="' . htmlspecialchars(get_csrf_token(), ENT_QUOTES, 'UTF-8') . '">';
}

/**
 * Validate a CSRF token from form submission
 *
 * Uses hash_equals to prevent timing attacks
 *
 * @param string $token The CSRF token from POST data
 * @return bool True if token is valid, false otherwise
 */
function validate_csrf_token(string $token): bool {
    return !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * Regenerate CSRF token (use after successful login or form submission)
 *
 * Returns the new token for use in subsequent forms
 *
 * @return string The new CSRF token
 */
function rotate_csrf_token(): string {
    $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    return $_SESSION['csrf_token'];
}