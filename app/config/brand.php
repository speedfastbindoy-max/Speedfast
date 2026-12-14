<?php
// app/config/brand.php - Shared branding and support details for customer messages.

require_once __DIR__ . '/../../config/env.php';

$appUrl = trim((string) getenv('SF_APP_URL'));
if ($appUrl === '') {
    $appUrl = 'http://localhost/SPEEDFAST';
}

return [
    'name' => 'SPEEDFAST',
    'legal_name' => 'SpeedFast Bindoy',
    'tagline' => 'Reliable fiber internet for homes and businesses.',
    'support_email' => 'speedfastbindoy@gmail.com',
    'support_phone' => '09929587735',
    'office_hours' => 'Monday to Saturday, 8:00 AM - 5:00 PM',
    'app_url' => rtrim($appUrl, '/'),
];
