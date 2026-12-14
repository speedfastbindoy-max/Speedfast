<?php
// config/helpers.php - Central helper functions for RaySirPay / SPEEDFAST

if (session_status() === PHP_SESSION_NONE) session_start();

/**
 * Start session if not already started
 */
function start_session(): void {
    if (session_status() === PHP_SESSION_NONE) {
        session_start();
    }
}

/**
 * Check if user is logged in
 */
function is_logged_in(): bool {
    return isset($_SESSION['user_id']);
}

/**
 * Check if user has role
 */
function has_role(string $role): bool {
    return is_logged_in() && ($_SESSION['role'] ?? '') === $role;
}

/**
 * Check if user is Admin
 */
function is_admin(): bool {
    return has_role('Admin');
}

/**
 * Check if user is Cashier
 */
function is_cashier(): bool {
    return has_role('Cashier');
}

/**
 * Get sanitized input with default
 */
function get_input(string $key, string $default = '', int $flags = FILTER_DEFAULT): mixed {
    return filter_input(INPUT_POST, $key, $flags) ?? $default;
}

/**
 * Read a scalar query-string value as a trimmed string.
 * Arrays are ignored so malformed input cannot trigger a TypeError.
 */
function query_string(string $key, string $default = ''): string {
    $value = $_GET[$key] ?? null;
    return is_string($value) ? trim($value) : $default;
}

/**
 * Read a scalar POST value as a trimmed string.
 * Arrays are ignored so malformed input cannot trigger a TypeError.
 */
function post_string(string $key, string $default = ''): string {
    $value = $_POST[$key] ?? null;
    return is_string($value) ? trim($value) : $default;
}

/**
 * Validate CSRF token
 */
function validate_csrf(string $token): bool {
    return !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

/**
 * URL safe base for this application
 */
function base_url(): string {
    return '/SPEEDFAST/';
}

/**
 * Safe redirect with exit
 */
function redirect(string $url): never {
    header("Location: $url");
    exit();
}