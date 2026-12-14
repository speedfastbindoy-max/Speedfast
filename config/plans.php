<?php
// config/plans.php - Public service plan loader.
// Reads plans from the services table so the marketing site cannot drift from
// the plans used for applications and billing. Falls back to the seeded plans
// when the database is unavailable (for example during local setup).

require_once __DIR__ . '/env.php';

if (!function_exists('load_service_plans')) {
    function load_service_plans(): array
    {
        static $plans = null;
        if ($plans !== null) {
            return $plans;
        }

        $fallback = [
            [
                'service_id' => 1,
                'name' => 'Everyday',
                'rate' => 700.00,
                'description' => 'For browsing, messaging, and daily essentials.',
            ],
            [
                'service_id' => 2,
                'name' => 'Connected',
                'rate' => 900.00,
                'description' => 'For busy homes, online learning, and streaming.',
            ],
            [
                'service_id' => 3,
                'name' => 'More speed',
                'rate' => 1100.00,
                'description' => 'For households with more connected devices.',
            ],
        ];

        $host = (string) getenv('SPEEDFAST_DB_HOST');
        $user = (string) getenv('SPEEDFAST_DB_USER');
        $pass = (string) getenv('SPEEDFAST_DB_PASS');
        $name = (string) getenv('SPEEDFAST_DB_NAME');

        if ($host === '' || $user === '' || $name === '') {
            return $plans = $fallback;
        }

        try {
            mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);
            $conn = mysqli_init();
            if (!$conn) {
                throw new RuntimeException('Could not initialize the database connection.');
            }
            $conn->options(MYSQLI_OPT_CONNECT_TIMEOUT, 2);
            $conn->real_connect($host, $user, $pass, $name);
            $conn->set_charset('utf8mb4');
            $result = $conn->query('SELECT service_id, service_name, monthly_rate, description FROM services ORDER BY monthly_rate ASC, service_id ASC');
            $rows = [];
            while ($row = $result->fetch_assoc()) {
                $rate = (float) $row['monthly_rate'];
                $rows[] = [
                    'service_id' => (int) $row['service_id'],
                    'name' => trim((string) $row['service_name']) !== '' ? $row['service_name'] : 'Monthly plan',
                    'rate' => $rate,
                    'description' => trim((string) $row['description']) !== '' ? $row['description'] : 'Monthly fiber internet service.',
                ];
            }
            $result->free();
            $conn->close();
            $plans = $rows !== [] ? $rows : $fallback;
        } catch (Throwable $e) {
            error_log('[RaySirPay public plans] ' . $e->getMessage());
            $plans = $fallback;
        }

        return $plans;
    }
}

if (!function_exists('plan_price')) {
    function plan_price(float $rate): string
    {
        $decimals = $rate === floor($rate) ? 0 : 2;
        return '₱' . number_format($rate, $decimals);
    }
}
