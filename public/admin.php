<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/src/bootstrap.php';

$flash = $_SESSION['admin_flash'] ?? null;
unset($_SESSION['admin_flash']);

function set_admin_flash(string $type, string $message): void
{
    $_SESSION['admin_flash'] = ['type' => $type, 'message' => $message];
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedToken = (string) ($_POST['csrf_token'] ?? '');
    if (!verify_csrf($submittedToken)) {
        set_admin_flash('error', 'Invalid or expired security token. Please try again.');
        header('Location: /admin.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');

    if ($action === 'login') {
        $username = trim((string) ($_POST['username'] ?? ''));
        $password = (string) ($_POST['password'] ?? '');

        $userOk = hash_equals($config['admin']['username'], $username);
        $passOk = hash_equals($config['admin']['password'], $password);

        if ($userOk && $passOk) {
            session_regenerate_id(true);
            $_SESSION['is_admin'] = true;
            set_admin_flash('success', 'Signed in to admin view.');
        } else {
            set_admin_flash('error', 'Incorrect username or password.');
        }

        header('Location: /admin.php');
        exit;
    }

    if ($action === 'logout') {
        $_SESSION = [];
        session_regenerate_id(true);
        set_admin_flash('success', 'Signed out.');
        header('Location: /admin.php');
        exit;
    }

    if ($action === 'cancel') {
        if (!is_admin_authenticated()) {
            set_admin_flash('error', 'Please sign in first.');
            header('Location: /admin.php');
            exit;
        }

        $bookingId = filter_input(INPUT_POST, 'booking_id', FILTER_VALIDATE_INT);
        $returnFilter = (string) ($_POST['return_filter'] ?? 'all');
        $allowedFilter = in_array($returnFilter, ['all', 'confirmed', 'cancelled'], true) ? $returnFilter : 'all';

        if (!$bookingId || $bookingId <= 0) {
            set_admin_flash('error', 'Invalid booking ID.');
        } else {
            try {
                $repository = get_booking_repository($config);
                $cancelled = $repository->cancelBooking($bookingId);
                if ($cancelled) {
                    set_admin_flash('success', "Booking #{$bookingId} was cancelled. Its time slot is now free again.");
                } else {
                    set_admin_flash('error', "Booking #{$bookingId} was already cancelled or not found.");
                }
            } catch (Throwable $e) {
                error_log('Admin cancel failed: ' . $e->getMessage());
                set_admin_flash('error', 'Could not cancel the booking right now. Please try again.');
            }
        }

        header('Location: /admin.php?status=' . urlencode($allowedFilter));
        exit;
    }
}

$isAuthenticated = is_admin_authenticated();
$statusFilter = (string) ($_GET['status'] ?? 'all');
if (!in_array($statusFilter, ['all', 'confirmed', 'cancelled'], true)) {
    $statusFilter = 'all';
}

$bookings = [];
$counts = ['all' => 0, 'confirmed' => 0, 'cancelled' => 0, 'upcoming' => 0];
$dbError = null;
$tz = $slotService->timezone();

if ($isAuthenticated) {
    try {
        $repository = get_booking_repository($config);
        $nowStr = (new DateTimeImmutable('now', $tz))->format('Y-m-d H:i:s');
        $counts = $repository->getCounts($nowStr);
        $bookings = $repository->listBookings($statusFilter === 'all' ? null : $statusFilter);
    } catch (Throwable $e) {
        error_log('GET /admin.php failed: ' . $e->getMessage());
        $dbError = 'Could not load bookings from the database.';
    }
}

$token = csrf_token();
?>
<!doctype html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($config['app']['salon_name']) ?></title>
    <link rel="stylesheet" href="/assets/style.css">
</head>
<body>
    <header class="site-header">
        <div class="container header-inner">
            <div>
                <a class="brand" href="/"><?= e($config['app']['salon_name']) ?></a>
                <p class="subtitle">Salon Booking Admin &middot; <?= e($config['app']['timezone']) ?></p>
            </div>
            <nav class="nav-links" aria-label="Primary">
                <a href="/" class="nav-link">Book a Slot</a>
                <a href="/admin.php" class="nav-link active">Admin</a>
                <?php if ($isAuthenticated): ?>
                    <form method="post" action="/admin.php" class="inline-form">
                        <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                        <input type="hidden" name="action" value="logout">
                        <button type="submit" class="nav-link nav-button">Sign out</button>
                    </form>
                <?php endif; ?>
            </nav>
        </div>
    </header>

    <main class="container page-main">
        <?php if (is_array($flash)): ?>
            <div class="banner <?= $flash['type'] === 'success' ? 'banner-success' : 'banner-error' ?>" role="status">
                <?= e($flash['message']) ?>
            </div>
        <?php endif; ?>

        <?php if (!$isAuthenticated): ?>
            <section class="card login-card">
                <h1>Admin Sign In</h1>
                <p class="muted">Sign in to view all salon bookings or cancel an appointment.</p>

                <form method="post" action="/admin.php">
                    <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                    <input type="hidden" name="action" value="login">

                    <div class="field">
                        <label for="username">Username</label>
                        <input type="text" id="username" name="username" autocomplete="username" required autofocus>
                    </div>

                    <div class="field">
                        <label for="password">Password</label>
                        <input type="password" id="password" name="password" autocomplete="current-password" required>
                    </div>

                    <button type="submit" class="btn btn-primary btn-full">Sign in</button>
                </form>

                <p class="form-note">Demo credentials are documented in the project README.</p>
            </section>
        <?php else: ?>
            <section class="intro-row">
                <div>
                    <h1>Salon Bookings</h1>
                    <p class="muted">Cancelling a booking keeps its record and immediately frees the 30-minute slot.</p>
                </div>
                <a href="/admin.php?status=<?= e($statusFilter) ?>" class="btn btn-secondary">Refresh</a>
            </section>

            <div class="stats-grid">
                <div class="stat-card">
                    <span class="stat-label">Upcoming confirmed</span>
                    <strong class="stat-value"><?= $counts['upcoming'] ?></strong>
                </div>
                <div class="stat-card">
                    <span class="stat-label">Total confirmed</span>
                    <strong class="stat-value"><?= $counts['confirmed'] ?></strong>
                </div>
                <div class="stat-card">
                    <span class="stat-label">Cancelled</span>
                    <strong class="stat-value"><?= $counts['cancelled'] ?></strong>
                </div>
            </div>

            <div class="filter-tabs" role="navigation" aria-label="Filter bookings by status">
                <a href="/admin.php?status=all" class="filter-tab<?= $statusFilter === 'all' ? ' is-active' : '' ?>">
                    All (<?= $counts['all'] ?>)
                </a>
                <a href="/admin.php?status=confirmed" class="filter-tab<?= $statusFilter === 'confirmed' ? ' is-active' : '' ?>">
                    Confirmed (<?= $counts['confirmed'] ?>)
                </a>
                <a href="/admin.php?status=cancelled" class="filter-tab<?= $statusFilter === 'cancelled' ? ' is-active' : '' ?>">
                    Cancelled (<?= $counts['cancelled'] ?>)
                </a>
            </div>

            <?php if ($dbError !== null): ?>
                <div class="banner banner-error" role="alert"><?= e($dbError) ?></div>
            <?php elseif ($bookings === []): ?>
                <section class="card">
                    <p class="empty-state">No bookings found for this filter.</p>
                </section>
            <?php else: ?>
                <section class="card table-card">
                    <div class="table-wrap">
                        <table>
                            <thead>
                                <tr>
                                    <th>ID</th>
                                    <th>Appointment Slot</th>
                                    <th>Customer</th>
                                    <th>Phone</th>
                                    <th>Status</th>
                                    <th>Booked At</th>
                                    <th class="col-action">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($bookings as $booking): ?>
                                    <tr>
                                        <td>#<?= (int) $booking['id'] ?></td>
                                        <td>
                                            <strong><?= e(format_slot_label((string) $booking['slot_start'], $tz)) ?></strong>
                                            <div class="cell-sub">until <?= e(format_time_label((string) $booking['slot_end'], $tz)) ?></div>
                                        </td>
                                        <td><?= e((string) $booking['customer_name']) ?></td>
                                        <td><?= e((string) $booking['customer_phone']) ?></td>
                                        <td>
                                            <?php if ($booking['status'] === 'confirmed'): ?>
                                                <span class="badge badge-confirmed">Confirmed</span>
                                            <?php else: ?>
                                                <span class="badge badge-cancelled">Cancelled</span>
                                                <?php if (!empty($booking['cancelled_at'])): ?>
                                                    <div class="cell-sub"><?= e((string) $booking['cancelled_at']) ?></div>
                                                <?php endif; ?>
                                            <?php endif; ?>
                                        </td>
                                        <td class="cell-sub"><?= e((string) $booking['created_at']) ?></td>
                                        <td class="col-action">
                                            <?php if ($booking['status'] === 'confirmed'): ?>
                                                <form
                                                    method="post"
                                                    action="/admin.php"
                                                    class="inline-form js-cancel-form"
                                                    data-booking-id="<?= (int) $booking['id'] ?>"
                                                    data-customer-name="<?= e((string) $booking['customer_name']) ?>"
                                                >
                                                    <input type="hidden" name="csrf_token" value="<?= e($token) ?>">
                                                    <input type="hidden" name="action" value="cancel">
                                                    <input type="hidden" name="booking_id" value="<?= (int) $booking['id'] ?>">
                                                    <input type="hidden" name="return_filter" value="<?= e($statusFilter) ?>">
                                                    <button type="submit" class="btn btn-danger btn-sm">Cancel</button>
                                                </form>
                                            <?php else: ?>
                                                <span class="muted">—</span>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </section>
            <?php endif; ?>
        <?php endif; ?>
    </main>

    <script>
        document.querySelectorAll('.js-cancel-form').forEach((form) => {
            form.addEventListener('submit', (event) => {
                const id = form.dataset.bookingId || '';
                const name = form.dataset.customerName || '';
                const ok = window.confirm(`Cancel booking #${id} for ${name}? The slot will become free immediately.`);
                if (!ok) {
                    event.preventDefault();
                }
            });
        });
    </script>
</body>
</html>
