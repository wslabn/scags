<?php
// Included at the top of every page after requireLogin()
// Usage: include __DIR__ . '/../layout.php';  (or same dir)
// Set $pageTitle before including.
$pageTitle = $pageTitle ?? APP_NAME;
$user = currentUser();
// Is this person clocked in? (Quietly skipped if the time clock tables are not installed yet.)
$clockedIn = false;
try {
    require_once __DIR__ . '/lib/timeclock.php';
    $clockedIn = (bool)openTimeEntry(getDB(), (int)$user['id']);
} catch (\Throwable $e) {
    $clockedIn = false;
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> – <?= APP_NAME ?></title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.2/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= APP_URL ?>/assets/css/app.css">
    <?= $extraHead ?? '' ?>
</head>
<body>

<?php
// Menu data. New inquiries show a badge on the Sales menu as well as on the Inquiries link.
$newInquiries = 0;
try { $newInquiries = (int)getDB()->query("SELECT COUNT(*) FROM quote_requests WHERE status = 'new'")->fetchColumn(); } catch (\Throwable $e) {}
// The Time Clock shortcut sits in the top bar so it is one tap away on a phone
$clockButton = '<a href="' . APP_URL . '/time/clock.php" class="btn btn-sm ' . ($clockedIn ? 'btn-success' : 'btn-outline-light') . '">'
             . '<i class="bi bi-clock"></i> ' . ($clockedIn ? 'Clocked in' : 'Clock in') . '</a>';
?>
<nav class="navbar navbar-expand-lg navbar-dark bg-primary">
    <div class="container-fluid">
        <a class="navbar-brand fw-bold" href="<?= APP_URL ?>/dashboard.php">
            <i class="bi bi-droplet-fill me-1"></i> <?= APP_NAME ?>
        </a>
        <span class="d-lg-none ms-auto me-2"><?= $clockButton ?></span>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#navMenu">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="navMenu">
            <ul class="navbar-nav me-auto">
                <li class="nav-item">
                    <a class="nav-link" href="<?= APP_URL ?>/dashboard.php">
                        <i class="bi bi-speedometer2"></i> Dashboard
                    </a>
                </li>
                <li class="nav-item">
                    <a class="nav-link" href="<?= APP_URL ?>/customers/index.php">
                        <i class="bi bi-people"></i> Customers
                    </a>
                </li>

                <?php if (isAdmin()): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                        <i class="bi bi-clipboard-check"></i> Jobs
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?= APP_URL ?>/jobs/index.php"><i class="bi bi-clipboard-check me-2"></i>All Jobs</a></li>
                        <li><a class="dropdown-item" href="<?= APP_URL ?>/schedule/index.php"><i class="bi bi-calendar3 me-2"></i>Master Schedule</a></li>
                    </ul>
                </li>
                <?php else: ?>
                <li class="nav-item">
                    <a class="nav-link" href="<?= APP_URL ?>/jobs/index.php">
                        <i class="bi bi-clipboard-check"></i> Jobs
                    </a>
                </li>
                <?php endif; ?>

                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                        <i class="bi bi-funnel"></i> Sales<?php if ($newInquiries): ?> <span class="badge bg-danger"><?= $newInquiries ?></span><?php endif; ?>
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?= APP_URL ?>/leads/index.php"><i class="bi bi-funnel me-2"></i>Leads</a></li>
                        <li><a class="dropdown-item" href="<?= APP_URL ?>/inquiries/index.php"><i class="bi bi-envelope me-2"></i>Inquiries<?php if ($newInquiries): ?> <span class="badge bg-danger ms-1"><?= $newInquiries ?></span><?php endif; ?></a></li>
                    </ul>
                </li>

                <?php if (isAdmin()): ?>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                        <i class="bi bi-cash-coin"></i> Money
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?= APP_URL ?>/invoices/index.php"><i class="bi bi-file-earmark-text me-2"></i>Invoices</a></li>
                        <li><a class="dropdown-item" href="<?= APP_URL ?>/expenses/index.php"><i class="bi bi-receipt me-2"></i>Expenses</a></li>
                    </ul>
                </li>

                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                        <i class="bi bi-gear"></i> Admin
                    </a>
                    <ul class="dropdown-menu">
                        <li><a class="dropdown-item" href="<?= APP_URL ?>/time/index.php"><i class="bi bi-clock-history me-2"></i>Timesheets</a></li>
                        <li><a class="dropdown-item" href="<?= APP_URL ?>/users/index.php"><i class="bi bi-person-gear me-2"></i>Users</a></li>
                        <li><a class="dropdown-item" href="<?= APP_URL ?>/services/index.php"><i class="bi bi-grid me-2"></i>Services</a></li>
                    </ul>
                </li>
                <?php else: ?>
                <li class="nav-item">
                    <a class="nav-link" href="<?= APP_URL ?>/expenses/index.php">
                        <i class="bi bi-receipt"></i> Expenses
                    </a>
                </li>
                <?php endif; ?>
            </ul>

            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item d-none d-lg-block me-2"><?= $clockButton ?></li>
                <li class="nav-item dropdown">
                    <a class="nav-link dropdown-toggle" href="#" data-bs-toggle="dropdown">
                        <i class="bi bi-person-circle"></i> <?= e($user['name']) ?>
                    </a>
                    <ul class="dropdown-menu dropdown-menu-end">
                        <li><span class="dropdown-item-text text-muted small"><?= e($user['role']) ?></span></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= APP_URL ?>/schedule/my.php"><i class="bi bi-person-check me-2"></i>My Schedule</a></li>
                        <li><a class="dropdown-item" href="<?= APP_URL ?>/time/clock.php"><i class="bi bi-clock me-2"></i>Time Clock<?php if ($clockedIn): ?> <span class="badge bg-success ms-1">In</span><?php endif; ?></a></li>
                        <li><hr class="dropdown-divider"></li>
                        <li><a class="dropdown-item" href="<?= APP_URL ?>/logout.php">Sign Out</a></li>
                    </ul>
                </li>
            </ul>
        </div>
    </div>
</nav>

<div class="container-fluid py-4 px-4">
