<?php
// config/env.php - Load local environment variables from the project .env file.
// Keeping this in one place lets both the database connection and the public
// plan loader read the same configuration.

if (!function_exists('speedfast_load_env')) {
    function speedfast_load_env(): void
    {
        static $loaded = false;
        if ($loaded) {
            return;
        }
        $loaded = true;

        $envPath = __DIR__ . '/../.env';
        if (!is_file($envPath)) {
            return;
        }

        $lines = file($envPath, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === '#') {
                continue;
            }
            if (!preg_match('/^([A-Za-z_][A-Za-z0-9_]*)=(.*)$/', $line, $matches)) {
                continue;
            }
            $key = $matches[1];
            $val = $matches[2];
            if (strlen($val) >= 2 && $val[0] === '"' && $val[strlen($val) - 1] === '"') {
                $val = substr($val, 1, -1);
            }
            if (!getenv($key)) {
                putenv("{$key}={$val}");
            }
        }
    }
}

speedfast_load_env();
