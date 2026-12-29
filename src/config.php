<?php

declare(strict_types=1);

function load_env_file(string $path): void
{
    if (!is_file($path) || !is_readable($path)) {
        return;
    }

    $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    if ($lines === false) {
        return;
    }

    foreach ($lines as $line) {
        $trimmed = trim($line);
        if ($trimmed === '' || str_starts_with($trimmed, '#')) {
            continue;
        }

        $eqPos = strpos($trimmed, '=');
        if ($eqPos === false) {
            continue;
        }

        $key = trim(substr($trimmed, 0, $eqPos));
        $val = trim(substr($trimmed, $eqPos + 1));

        if ($key === '' || getenv($key) !== false) {
            continue;
        }

        if (strlen($val) >= 2) {
            $first = $val[0];
            $last = $val[strlen($val) - 1];
            if (($first === '"' && $last === '"') || ($first === "'" && $last === "'")) {
                $val = substr($val, 1, -1);
            }
        }

        putenv($key . '=' . $val);
        $_ENV[$key] = $val;
    }
}

load_env_file(dirname(__DIR__) . '/.env');

function env_value(string $key, string $default): string
{
    $value = getenv($key);
    return ($value === false || $value === '') ? $default : $value;
}

return [
    'db' => [
        'host' => env_value('DB_HOST', '127.0.0.1'),
        'port' => (int) env_value('DB_PORT', '3306'),
        'name' => env_value('DB_NAME', 'salon_booking'),
        'user' => env_value('DB_USER', 'salon_user'),
        'pass' => env_value('DB_PASS', 'salon_pass_change_me'),
    ],
    'app' => [
        'timezone' => env_value('APP_TIMEZONE', 'Asia/Kolkata'),
        'salon_name' => env_value('SALON_NAME', 'Book Now'),
        'salon_address' => env_value('SALON_ADDRESS', 'Malad West'),
        'open_hour' => max(0, min(23, (int) env_value('SALON_OPEN_HOUR', '9'))),
        'close_hour' => max(1, min(24, (int) env_value('SALON_CLOSE_HOUR', '18'))),
        'slot_minutes' => max(15, (int) env_value('SLOT_MINUTES', '30')),
        'days_ahead' => max(1, min(30, (int) env_value('BOOKING_DAYS_AHEAD', '7'))),
    ],
    'admin' => [
        'username' => env_value('ADMIN_USERNAME', 'shrey'),
        'password' => env_value('ADMIN_PASSWORD', 'shrey'),
    ],
];
