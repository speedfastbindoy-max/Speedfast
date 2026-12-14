<?php
// app/config/sms.php - SMS delivery mode and local simulator settings.

require_once __DIR__ . '/../../config/env.php';

return [
    'mode' => trim((string) getenv('SF_SMS_MODE')) ?: 'simulator',
    'sender_name' => 'SPEEDFAST',
    'simulator_prefix' => '[LOCAL SIMULATION - NOT DELIVERED]',
    'log_path' => __DIR__ . '/../../storage/logs/sms-simulator.log',
];
