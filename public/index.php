<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

$dbError = null;
$availability = [
    'timezone' => $config['app']['timezone'],
    'days' => [],
];

try {
    $repository = get_booking_repository($config);
    $availability = $slotService->buildAvailability($repository);
} catch (Throwable $e) {
    error_log('GET /index.php failed: ' . $e->getMessage());
    $dbError = 'We could not load available slots right now. Please check that the database is running and refresh.';
}

$activeDayIndex = 0;
foreach ($availability['days'] as $idx => $day) {
    if ($day['free_count'] > 0) {
        $activeDayIndex = $idx;
        break;
    }
}

$token = csrf_token();
$openLabel = date('g:i A', mktime($config['app']['open_hour'], 0));
$closeLabel = date('g:i A', mktime($config['app']['close_hour'], 0));
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="<?= e($token) ?>">
    <title><?= e($config['app']['salon_name']) ?></title>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container header-inner">
            <div>
                <a class="brand" href="/"><?= e($config['app']['salon_name']) ?></a>
                <p class="subtitle">
                    <?= e($config['app']['salon_address']) ?> &middot;
                    Salon Booking &middot;
                    Open daily <?= e($openLabel) ?> – <?= e($closeLabel) ?> &middot;
                    <?= (int) $config['app']['slot_minutes'] ?>-min appointments
                </p>
            </div>
            <nav class="nav-links" aria-label="Primary">
                <a href="/" class="nav-link active">Book a Slot</a>
                <a href="/admin.php" class="nav-link">Admin</a>
            </nav>
        </div>
    </header>

    <main class="container page-main">
        <section class="intro-row">
            <div>
                <h1>Pick a free salon time slot</h1>
                <p class="muted">
                    Showing available <?= (int) $config['app']['slot_minutes'] ?>-minute appointments for the next
                    <?= (int) $config['app']['days_ahead'] ?> days
                    (<?= e($availability['timezone']) ?>).
                </p>
            </div>
            <button type="button" class="btn btn-secondary" id="refreshSlotsBtn">Refresh slots</button>
        </section>

        <div id="statusBanner" class="banner" role="status" aria-live="polite" hidden></div>

        <?php if ($dbError !== null): ?>
            <div class="banner banner-error" role="alert">
                <?= e($dbError) ?>
            </div>
        <?php else: ?>
            <div class="booking-layout">
                <section class="card slots-card" aria-label="Available days and times">
                    <div class="day-tabs" id="dayTabs" role="tablist" aria-label="Select a day">
                        <?php foreach ($availability['days'] as $idx => $day): ?>
                            <button
                                type="button"
                                role="tab"
                                class="day-tab<?= $idx === $activeDayIndex ? ' is-active' : '' ?>"
                                data-day-index="<?= $idx ?>"
                                aria-selected="<?= $idx === $activeDayIndex ? 'true' : 'false' ?>"
                            >
                                <span class="day-name"><?= e($day['day_label']) ?></span>
                                <span class="day-date"><?= e($day['date_label']) ?></span>
                                <span class="day-count"><?= (int) $day['free_count'] ?> free</span>
                            </button>
                        <?php endforeach; ?>
                    </div>

                    <div id="slotsPanel" class="slots-panel">
                        <?php $activeDay = $availability['days'][$activeDayIndex] ?? null; ?>
                        <?php if ($activeDay && $activeDay['slots'] !== []): ?>
                            <div class="slot-grid">
                                <?php foreach ($activeDay['slots'] as $slot): ?>
                                    <button
                                        type="button"
                                        class="slot-btn"
                                        data-slot-start="<?= e($slot['start']) ?>"
                                        data-slot-range="<?= e($slot['time_range']) ?>"
                                        data-slot-day="<?= e($activeDay['day_label'] . ', ' . $activeDay['date_label']) ?>"
                                    >
                                        <?= e($slot['label']) ?>
                                    </button>
                                <?php endforeach; ?>
                            </div>
                        <?php else: ?>
                            <p class="empty-state">No free slots remaining for this day. Please pick another day.</p>
                        <?php endif; ?>
                    </div>
                </section>

                <aside class="card form-card" aria-label="Booking details">
                    <h2>Your Details</h2>
                    <form id="bookingForm" novalidate>
                        <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                        <input type="hidden" name="slot_start" id="selectedSlotInput" value="">

                        <div class="selected-slot-box" id="selectedSlotBox">
                            <span class="selected-label">Selected time</span>
                            <strong id="selectedSlotText">Choose a slot on the left</strong>
                        </div>

                        <div class="field">
                            <label for="customerName">Full name</label>
                            <input
                                type="text"
                                id="customerName"
                                name="customer_name"
                                placeholder="e.g. Shrey Tarsaria"
                                maxlength="120"
                                autocomplete="name"
                                required
                            >
                        </div>

                        <div class="field">
                            <label for="customerPhone">Phone number</label>
                            <input
                                type="tel"
                                id="customerPhone"
                                name="customer_phone"
                                placeholder="e.g. +91 9969992206"
                                maxlength="30"
                                autocomplete="tel"
                                required
                            >
                        </div>

                        <button type="submit" class="btn btn-primary btn-full" id="bookSubmitBtn" disabled>
                            Book Appointment
                        </button>
                    </form>

                    <p class="form-note">
                        Instant confirmation. Each slot can only be held by one visitor — enforced directly by the database.
                    </p>
                </aside>
            </div>

            <script>
                window.SALON_INITIAL_DATA = <?= json_encode($availability, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) ?>;
            </script>
        <?php endif; ?>

        <noscript>
            <p class="banner banner-error">JavaScript is required to select and book slots interactively.</p>
        </noscript>
    </main>

    <script src="/assets/app.js"></script>
</body>
</html>
