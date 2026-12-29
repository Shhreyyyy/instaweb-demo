<?php

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/src/bootstrap.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['ok' => false, 'error' => 'Method not allowed.'], 405);
}

$contentType = $_SERVER['CONTENT_TYPE'] ?? '';
$input = [];
if (str_contains(strtolower($contentType), 'application/json')) {
    $rawBody = file_get_contents('php://input');
    $decoded = $rawBody !== false ? json_decode($rawBody, true) : null;
    if (!is_array($decoded)) {
        json_response(['ok' => false, 'error' => 'Invalid JSON payload.'], 400);
    }
    $input = $decoded;
} else {
    $input = $_POST;
}

$submittedToken = (string) ($input['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? ''));
if (!verify_csrf($submittedToken)) {
    json_response([
        'ok' => false,
        'code' => 'INVALID_CSRF',
        'error' => 'Your session expired. Please refresh the page and try again.',
    ], 403);
}

$rawSlot = is_string($input['slot_start'] ?? null) ? $input['slot_start'] : '';
$rawName = is_string($input['customer_name'] ?? null) ? $input['customer_name'] : '';
$rawPhone = is_string($input['customer_phone'] ?? null) ? $input['customer_phone'] : '';

$errors = [];

$validSlot = $slotService->validateRequestedSlot($rawSlot);
if ($validSlot === null) {
    $errors['slot_start'] = 'Please choose a valid upcoming 30-minute slot within the next 7 days.';
}

$customerName = normalize_customer_name($rawName);
if ($customerName === null) {
    $errors['customer_name'] = 'Please enter your name (2 to 120 characters).';
}

$customerPhone = normalize_customer_phone($rawPhone);
if ($customerPhone === null) {
    $errors['customer_phone'] = 'Please enter a valid phone number (7 to 15 digits).';
}

if ($errors !== []) {
    json_response([
        'ok' => false,
        'code' => 'VALIDATION_ERROR',
        'error' => reset($errors),
        'fields' => $errors,
    ], 422);
}

try {
    $repository = get_booking_repository($config);
    $booking = $repository->createBooking(
        $validSlot['start'],
        $validSlot['end'],
        $customerName,
        $customerPhone
    );

    $tz = $slotService->timezone();
    json_response([
        'ok' => true,
        'message' => 'Your appointment is confirmed!',
        'booking' => [
            'id' => $booking['id'],
            'slot_start' => $booking['slot_start'],
            'slot_end' => $booking['slot_end'],
            'slot_label' => format_slot_label($booking['slot_start'], $tz),
            'customer_name' => $booking['customer_name'],
            'customer_phone' => $booking['customer_phone'],
            'status' => $booking['status'],
        ],
    ], 201);
} catch (SlotAlreadyBookedException $e) {
    json_response([
        'ok' => false,
        'code' => 'SLOT_TAKEN',
        'error' => $e->getMessage(),
    ], 409);
} catch (Throwable $e) {
    error_log('POST /api/book.php failed: ' . $e->getMessage());
    json_response([
        'ok' => false,
        'code' => 'SERVER_ERROR',
        'error' => 'Could not complete your booking right now. Please try again.',
    ], 500);
}
