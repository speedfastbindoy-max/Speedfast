<?php
// config/db.php - Database connection for RaySirPay / SPEEDFAST
// All database credentials can be provided via environment variables OR a .env file.
// Default values for 'localhost'/'root'/'speedfast_db' are intentionally removed
// to prevent accidental use of default credentials in production.

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

require_once __DIR__ . '/env.php';

$requiredEnv = ['SPEEDFAST_DB_HOST', 'SPEEDFAST_DB_USER', 'SPEEDFAST_DB_PASS', 'SPEEDFAST_DB_NAME'];
foreach ($requiredEnv as $env) {
    $val = getenv($env);
    if (!$val) {
        error_log('[RaySirPay] Missing required environment variable: ' . $env);
        http_response_code(500);
        exit('Configuration error. Contact system administrator.');
    }
}

$servername = getenv('SPEEDFAST_DB_HOST');
$username   = getenv('SPEEDFAST_DB_USER');
$password   = getenv('SPEEDFAST_DB_PASS');
$dbname     = getenv('SPEEDFAST_DB_NAME');

// Automatic database creation is opt-in. Production deployments should
// import the sanitized schema and leave this disabled.
$autoSetup = strtolower(trim((string) getenv('SF_DB_AUTO_SETUP')));
$autoSetupEnabled = in_array($autoSetup, ['1', 'true', 'yes', 'on'], true);

try {
    $conn = new mysqli($servername, $username, $password);
    $conn->set_charset('utf8mb4');

    try {
        $conn->select_db($dbname);
    } catch (mysqli_sql_exception $e) {
        if (!$autoSetupEnabled) {
            throw new RuntimeException('Database does not exist and automatic setup is disabled. Import config/speedfast_db.sql or set SF_DB_AUTO_SETUP=1 for local setup.');
        }
        $safeDbName = preg_replace('/[^a-zA-Z0-9_]/', '', $dbname);
        if ($safeDbName === '') {
            throw new RuntimeException('Invalid database name.');
        }
        $conn->query("CREATE DATABASE IF NOT EXISTS `{$safeDbName}` CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci");
        $conn->select_db($safeDbName);

        $sqlPath = __DIR__ . '/speedfast_db.sql';
        if (is_file($sqlPath)) {
            $sql = file_get_contents($sqlPath);
            if ($sql === false) {
                throw new RuntimeException('Could not read the database setup file.');
            }
            // The schema contains DDL and public service-plan reference data only;
            // it does not contain customer, staff, or transaction records.
            // Point the setup script at the configured database name instead of its hard-coded default.
            $sql = str_replace('speedfast_db', $safeDbName, $sql);
            if (trim($sql) !== '') {
                $conn->multi_query($sql);
                do {
                    if ($result = $conn->store_result()) {
                        $result->free();
                    }
                } while ($conn->more_results() && $conn->next_result());
            }
            $conn->select_db($safeDbName);
        }
    }
} catch (Throwable $e) {
    error_log('[RaySirPay database] ' . $e->getMessage());
    http_response_code(500);
    exit('Database connection failed. Check the local database settings and server logs.');
}
?>