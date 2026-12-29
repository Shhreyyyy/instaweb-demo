<?php

declare(strict_types=1);

$config = require __DIR__ . '/config.php';

date_default_timezone_set($config['app']['timezone']);

header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: SAMEORIGIN');
header('Referrer-Policy: strict-origin-when-cross-origin');

if (session_status() !== PHP_SESSION_ACTIVE) {
    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

require_once __DIR__ . '/Helpers.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/BookingRepository.php';
require_once __DIR__ . '/SlotService.php';

$slotService = new SlotService(
    $config['app']['timezone'],
    $config['app']['open_hour'],
    $config['app']['close_hour'],
    $config['app']['slot_minutes'],
    $config['app']['days_ahead']
);

function get_booking_repository(array $config): BookingRepository
{
    $pdo = Database::connect($config['db'], $config['app']['timezone']);
    return new BookingRepository($pdo);
}
