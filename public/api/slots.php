<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

try {
    $repository = get_booking_repository($config);
    $availability = $slotService->buildAvailability($repository);

    json_response([
        'ok' => true,
        'timezone' => $availability['timezone'],
        'slot_minutes' => $config['app']['slot_minutes'],
        'days' => $availability['days'],
    ]);
} catch (Throwable $e) {
    error_log('GET /api/slots.php failed: ' . $e->getMessage());
    json_response(['ok' => false, 'error' => 'Unable to load available slots right now.'], 500);
}
