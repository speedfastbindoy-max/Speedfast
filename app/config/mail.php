<?php
// app/config/mail.php - SMTP settings are supplied through environment
// variables so credentials are never committed to the repository.

require_once __DIR__ . '/../../config/env.php';

$mailEnv = static function (string $key, string $default = ''): string {
    $value = getenv($key);
    return is_string($value) ? trim($value) : $default;
};

return [
    'host' => $mailEnv('SF_SMTP_HOST'),
    'port' => (int) ($mailEnv('SF_SMTP_PORT', '587') ?: 587),
    'encryption' => $mailEnv('SF_SMTP_ENCRYPTION', 'tls'),

    'username' => $mailEnv('SF_SMTP_USERNAME'),
    'password' => $mailEnv('SF_SMTP_PASSWORD'),

    'from_email' => $mailEnv('SF_SMTP_FROM_EMAIL', $mailEnv('SF_SMTP_USERNAME')),
    'from_name' => $mailEnv('SF_SMTP_FROM_NAME', 'SPEEDFAST'),
];
