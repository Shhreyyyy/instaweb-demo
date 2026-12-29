<?php

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("Run this script from the command line.\n");
}

if (!function_exists('curl_multi_init')) {
    fwrite(STDERR, "The PHP cURL extension is required to run this script.\n");
    exit(1);
}

$options = getopt('', ['url::', 'requests::', 'slot::']);
$baseUrl = rtrim((string) ($options['url'] ?? 'http://127.0.0.1'), '/');
$requestCount = max(2, min(50, (int) ($options['requests'] ?? 10)));
$requestedSlot = isset($options['slot']) ? trim((string) $options['slot']) : '';

if ($requestedSlot === '') {
    $ch = curl_init($baseUrl . '/api/slots.php');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 10,
    ]);
    $rawSlots = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $curlErr = curl_error($ch);
    curl_close($ch);

    if ($rawSlots === false || $status !== 200) {
        fwrite(STDERR, "Failed to fetch /api/slots.php (HTTP {$status}): {$curlErr}\n");
        exit(1);
    }

    $data = json_decode($rawSlots, true);
    foreach ($data['days'] ?? [] as $day) {
        if (!empty($day['slots'][0]['start'])) {
            $requestedSlot = (string) $day['slots'][0]['start'];
            break;
        }
    }

    if ($requestedSlot === '') {
        fwrite(STDERR, "No free slots found in the next 7 days.\n");
        exit(1);
    }
}

echo "Target URL : {$baseUrl}\n";
echo "Target Slot: {$requestedSlot}\n";
echo "Visitors   : {$requestCount} simultaneous requests\n\n";

$sessions = [];
$cookieFiles = [];

for ($i = 1; $i <= $requestCount; $i++) {
    $cookieFile = tempnam(sys_get_temp_dir(), 'salon_test_');
    if ($cookieFile === false) {
        fwrite(STDERR, "Could not create temporary cookie file.\n");
        exit(1);
    }
    $cookieFiles[] = $cookieFile;

    $ch = curl_init($baseUrl . '/');
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEJAR => $cookieFile,
        CURLOPT_COOKIEFILE => $cookieFile,
        CURLOPT_TIMEOUT => 10,
    ]);
    $html = curl_exec($ch);
    $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);

    if ($html === false || $status !== 200) {
        fwrite(STDERR, "Session #{$i}: GET / failed (HTTP {$status}).\n");
        cleanup_files($cookieFiles);
        exit(1);
    }

    if (!preg_match('/<meta\s+name="csrf-token"\s+content="([^"]+)"/i', $html, $matches)) {
        fwrite(STDERR, "Session #{$i}: Could not find CSRF token on booking page.\n");
        cleanup_files($cookieFiles);
        exit(1);
    }

    $sessions[] = [
        'index' => $i,
        'cookie' => $cookieFile,
        'csrf' => html_entity_decode($matches[1], ENT_QUOTES | ENT_HTML5, 'UTF-8'),
    ];
}

$multi = curl_multi_init();
$handles = [];

foreach ($sessions as $session) {
    $i = $session['index'];
    $payload = json_encode([
        'csrf_token' => $session['csrf'],
        'slot_start' => $requestedSlot,
        'customer_name' => "Concurrent Test User {$i}",
        'customer_phone' => sprintf('+91 90000 %05d', $i),
    ], JSON_THROW_ON_ERROR);

    $ch = curl_init($baseUrl . '/api/book.php');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $payload,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_COOKIEFILE => $session['cookie'],
        CURLOPT_HTTPHEADER => [
            'Content-Type: application/json',
            'Accept: application/json',
            'X-CSRF-Token: ' . $session['csrf'],
        ],
        CURLOPT_TIMEOUT => 15,
    ]);

    curl_multi_add_handle($multi, $ch);
    $handles[$i] = $ch;
}

$running = null;
do {
    $mrc = curl_multi_exec($multi, $running);
    if ($running > 0 && curl_multi_select($multi, 0.2) === -1) {
        usleep(10000);
    }
} while ($running > 0 && $mrc === CURLM_OK);

$created = 0;
$conflicts = 0;
$other = 0;

foreach ($handles as $i => $ch) {
    $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $body = curl_multi_getcontent($ch);
    $decoded = is_string($body) ? json_decode($body, true) : null;
    $msg = is_array($decoded)
        ? (string) ($decoded['message'] ?? $decoded['error'] ?? $body)
        : (string) $body;

    if ($status === 201) {
        $created++;
    } elseif ($status === 409) {
        $conflicts++;
    } else {
        $other++;
    }

    printf("  Request #%-2d -> HTTP %d : %s\n", $i, $status, $msg);

    curl_multi_remove_handle($multi, $ch);
    curl_close($ch);
}

curl_multi_close($multi);
cleanup_files($cookieFiles);

echo "\nSummary: {$created} created (201), {$conflicts} rejected as conflict (409), {$other} other\n";

if ($created === 1 && $conflicts === ($requestCount - 1) && $other === 0) {
    echo "PASS: Exactly one concurrent request won the slot.\n";
    echo "Tip : You can cancel the winning test booking from /admin.php.\n";
    exit(0);
}

fwrite(STDERR, "FAIL: Expected 1x 201 and " . ($requestCount - 1) . "x 409.\n");
exit(1);

function cleanup_files(array $files): void
{
    foreach ($files as $file) {
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
