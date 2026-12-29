<?php

declare(strict_types=1);

function e(string|int|float|null $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function verify_csrf(?string $submitted): bool
{
    $expected = $_SESSION['csrf_token'] ?? '';
    if (!is_string($expected) || $expected === '' || !is_string($submitted) || $submitted === '') {
        return false;
    }

    return hash_equals($expected, $submitted);
}

function json_response(array $payload, int $statusCode = 200): never
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    header('Cache-Control: no-store');
    echo json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
    exit;
}

function normalize_customer_name(string $raw): ?string
{
    $collapsed = preg_replace('/\s+/', ' ', trim($raw));
    if ($collapsed === null) {
        return null;
    }

    $length = function_exists('mb_strlen') ? mb_strlen($collapsed) : strlen($collapsed);
    if ($length < 2 || $length > 120) {
        return null;
    }

    return $collapsed;
}

function normalize_customer_phone(string $raw): ?string
{
    $trimmed = trim($raw);
    if ($trimmed === '' || strlen($trimmed) > 30) {
        return null;
    }

    if (!preg_match('/^\+?[0-9\s\-().]+$/', $trimmed)) {
        return null;
    }

    $digits = preg_replace('/\D/', '', $trimmed);
    $digitCount = $digits === null ? 0 : strlen($digits);
    if ($digitCount < 7 || $digitCount > 15) {
        return null;
    }

    return $trimmed;
}

function is_admin_authenticated(): bool
{
    return !empty($_SESSION['is_admin']) && $_SESSION['is_admin'] === true;
}

function format_slot_label(string $dateTimeStr, DateTimeZone $tz): string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dateTimeStr, $tz);
    if ($dt === false) {
        return $dateTimeStr;
    }

    return $dt->format('D, M j • g:i A');
}

function format_time_label(string $dateTimeStr, DateTimeZone $tz): string
{
    $dt = DateTimeImmutable::createFromFormat('Y-m-d H:i:s', $dateTimeStr, $tz);
    if ($dt === false) {
        return $dateTimeStr;
    }

    return $dt->format('g:i A');
}
