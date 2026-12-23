<?php
require_once __DIR__ . '/auth.php';
requireLogin();
$pageTitle = 'Dashboard';
include __DIR__ . '/layout.php';

$db = getDB();

// Jobs this month
$stmt = $db->prepare("SELECT COUNT(*) FROM jobs WHERE MONTH(scheduled_date) = MONTH(CURDATE()) AND YEAR(scheduled_date) = YEAR(CURDATE())");
$stmt->execute();
$jobsThisMonth = $stmt->fetchColumn();

// Revenue collected this month: invoices paid this month (before tax, by payment date), plus
// jobs marked paid by hand that are not on any invoice (by scheduled date).
$stmt = $db->prepare("
    SELECT COALESCE((SELECT SUM(subtotal) FROM invoices
                     WHERE status = 'paid' AND MONTH(paid_date) = MONTH(CURDATE()) AND YEAR(paid_date) = YEAR(CURDATE())), 0)
         + COALESCE((SELECT SUM(price) FROM jobs j
                     WHERE j.status = 'paid' AND MONTH(j.scheduled_date) = MONTH(CURDATE()) AND YEAR(j.scheduled_date) = YEAR(CURDATE())
                       AND NOT EXISTS (SELECT 1 FROM invoice_items ii WHERE ii.job_id = j.id)), 0)
");
$stmt->execute();
$revenueThisMonth = $stmt->fetchColumn();

// Outstanding: unpaid invoices (including tax), plus jobs marked invoiced by hand that are not on any invoice
$stmt = $db->prepare("
    SELECT COALESCE((SELECT SUM(total) FROM invoices WHERE status = 'open'), 0)
         + COALESCE((SELECT SUM(price) FROM jobs j
                     WHERE j.status = 'invoiced'
                       AND NOT EXISTS (SELECT 1 FROM invoice_items ii WHERE ii.job_id = j.id)), 0)
");
$stmt->execute();
$outstanding = $stmt->fetchColumn();

// Ready to bill: completed jobs not on any invoice, plus drafts. Not counted as outstanding.
$stmt = $db->prepare("
    SELECT COALESCE((SELECT SUM(j.price) FROM jobs j
                     WHERE j.status = 'complete'
                       AND NOT EXISTS (SELECT 1 FROM invoice_items ii WHERE ii.job_id = j.id)), 0)
         + COALESCE((SELECT SUM(total) FROM invoices WHERE status = 'draft'), 0)
");
$stmt->execute();
$readyToBill = $stmt->fetchColumn();

// Expenses this month
$stmt = $db->prepare("SELECT COALESCE(SUM(amount),0) FROM expenses WHERE MONTH(expense_date) = MONTH(CURDATE()) AND YEAR(expense_date) = YEAR(CURDATE())");
$stmt->execute();
$expensesThisMonth = $stmt->fetchColumn();

// New inquiries
$stmt = $db->prepare("SELECT COUNT(*) FROM quote_requests WHERE status = 'new'");
$stmt->execute();
$newInquiries = $stmt->fetchColumn();

// Open leads and follow-ups
$openLeads = $db->query("SELECT COUNT(*) FROM leads WHERE status NOT IN ('won','lost')")->fetchColumn();
$followUpsDue = $db->query("SELECT COUNT(*) FROM leads WHERE status NOT IN ('won','lost') AND follow_up_date IS NOT NULL AND follow_up_date <= CURDATE()")->fetchColumn();
$followUps = $db->query("
    SELECT l.id, l.name, l.phone, l.service, l.status, l.follow_up_date, u.name AS assigned_name
    FROM leads l
    LEFT JOIN users u ON u.id = l.assigned_to
    WHERE l.status NOT IN ('won','lost')
    AND l.follow_up_date IS NOT NULL
    AND l.follow_up_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)
    ORDER BY l.follow_up_date ASC
    LIMIT 10
")->fetchAll();

// Scheduled jobs upcoming (next 7 days)
$stmt = $db->prepare("
    SELECT j.id, j.scheduled_date, j.service_type, j.status, j.price,
           c.first_name, c.last_name, c.address, c.city,
           l.name AS loc_name, l.city AS loc_city
    FROM jobs j
    JOIN customers c ON c.id = j.customer_id
    LEFT JOIN locations l ON l.id = j.location_id
    WHERE j.status IN ('scheduled','in_progress')
    AND j.scheduled_date BETWEEN CURDATE() AND DATE_ADD(CURDATE(), INTERVAL 7 DAY)
    ORDER BY j.scheduled_date ASC
    LIMIT 10
");
$stmt->execute();
$upcomingJobs = $stmt->fetchAll();

// Recent expenses
$stmt = $db->prepare("SELECT * FROM expenses ORDER BY expense_date DESC LIMIT 5");
$stmt->execute();
$recentExpenses = $stmt->fetchAll();

$statusColors = [
    'scheduled'   => 'secondary',
    'in_progress' => 'warning',
    'complete'    => 'info',
    'invoiced'    => 'primary',
    'paid'        => 'success',
];
?>

<h4 class="mb-4">Dashboard</h4>

<!-- Stat cards -->
<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-primary-subtle text-primary rounded-3 p-3 fs-3">
                    <i class="bi bi-clipboard-check"></i>
                </div>
                <div>
                    <div class="fs-2 fw-bold"><?= (int)$jobsThisMonth ?></div>
                    <div class="text-muted small">Jobs This Month</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-success-subtle text-success rounded-3 p-3 fs-3">
                    <i class="bi bi-cash-stack"></i>
                </div>
                <div>
                    <div class="fs-2 fw-bold">$<?= number_format($revenueThisMonth, 2) ?></div>
                    <div class="text-muted small">Revenue This Month</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="card border-0 shadow-sm h-100">
            <?php if (isAdmin()): ?><a href="<?= APP_URL ?>/invoices/index.php?status=unpaid" class="text-decoration-none text-dark"><?php endif; ?>
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-warning-subtle text-warning rounded-3 p-3 fs-3">
                    <i class="bi bi-hourglass-split"></i>
                </div>
                <div>
                    <div class="fs-2 fw-bold">$<?= number_format($outstanding, 2) ?></div>
                    <div class="text-muted small">Outstanding Invoices</div>
                </div>
            </div>
            <?php if (isAdmin()): ?></a><?php endif; ?>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="card border-0 shadow-sm h-100">
            <?php if (isAdmin()): ?><a href="<?= APP_URL ?>/invoices/index.php" class="text-decoration-none text-dark"><?php endif; ?>
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-primary-subtle text-primary rounded-3 p-3 fs-3">
                    <i class="bi bi-inbox-fill"></i>
                </div>
                <div>
                    <div class="fs-2 fw-bold">$<?= number_format($readyToBill, 2) ?></div>
                    <div class="text-muted small">Ready to Bill</div>
                </div>
            </div>
            <?php if (isAdmin()): ?></a><?php endif; ?>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="card border-0 shadow-sm h-100">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-danger-subtle text-danger rounded-3 p-3 fs-3">
                    <i class="bi bi-receipt"></i>
                </div>
                <div>
                    <div class="fs-2 fw-bold">$<?= number_format($expensesThisMonth, 2) ?></div>
                    <div class="text-muted small">Expenses This Month</div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="card border-0 shadow-sm h-100">
            <a href="<?= APP_URL ?>/inquiries/index.php?status=new" class="text-decoration-none text-dark">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-info-subtle text-info rounded-3 p-3 fs-3">
                    <i class="bi bi-envelope"></i>
                </div>
                <div>
                    <div class="fs-2 fw-bold"><?= (int)$newInquiries ?></div>
                    <div class="text-muted small">New Inquiries</div>
                </div>
            </div>
            </a>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="card border-0 shadow-sm h-100">
            <a href="<?= APP_URL ?>/leads/index.php" class="text-decoration-none text-dark">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-primary-subtle text-primary rounded-3 p-3 fs-3">
                    <i class="bi bi-person-lines-fill"></i>
                </div>
                <div>
                    <div class="fs-2 fw-bold"><?= (int)$openLeads ?></div>
                    <div class="text-muted small">Open Leads</div>
                </div>
            </div>
            </a>
        </div>
    </div>
    <div class="col-sm-6 col-xl-4">
        <div class="card border-0 shadow-sm h-100">
            <a href="<?= APP_URL ?>/leads/index.php" class="text-decoration-none text-dark">
            <div class="card-body d-flex align-items-center gap-3">
                <div class="stat-icon bg-danger-subtle text-danger rounded-3 p-3 fs-3">
                    <i class="bi bi-bell"></i>
                </div>
                <div>
                    <div class="fs-2 fw-bold"><?= (int)$followUpsDue ?></div>
                    <div class="text-muted small">Follow-ups Due</div>
                </div>
            </div>
            </a>
        </div>
    </div>
</div>

<div class="row g-4">
    <!-- Upcoming jobs -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <strong>Upcoming Jobs (Next 7 Days)</strong>
                <a href="<?= APP_URL ?>/jobs/add.php" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg"></i> Add Job
                </a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($upcomingJobs)): ?>
                    <p class="text-muted p-3 mb-0">No upcoming jobs scheduled.</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th>Customer</th>
                                <th>Service</th>
                                <th>Price</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($upcomingJobs as $job): ?>
                            <tr>
                                <td><?= e(date('M j', strtotime($job['scheduled_date']))) ?></td>
                                <td>
                                    <?= e(trim($job['first_name'] . ' ' . $job['last_name'])) ?>
                                    <?php if ($job['loc_name']): ?>
                                        <div class="small fw-semibold"><i class="bi bi-geo-alt"></i> <?= e($job['loc_name']) ?><?= $job['loc_city'] ? ' <span class="text-muted fw-normal">· ' . e($job['loc_city']) . '</span>' : '' ?></div>
                                    <?php else: ?>
                                        <div class="text-muted small"><?= e($job['city']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td><?= e($job['service_type']) ?></td>
                                <td><?= $job['price'] ? '$' . number_format($job['price'], 2) : '–' ?></td>
                                <td>
                                    <span class="badge bg-<?= $statusColors[$job['status']] ?? 'secondary' ?>">
                                        <?= e(str_replace('_', ' ', $job['status'])) ?>
                                    </span>
                                </td>
                                <td>
                                    <a href="<?= APP_URL ?>/jobs/edit.php?id=<?= $job['id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
            <div class="card-footer bg-white">
                <a href="<?= APP_URL ?>/jobs/index.php" class="text-decoration-none small">View all jobs →</a>
            </div>
        </div>
    </div>

    <!-- Recent expenses -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <strong>Recent Expenses</strong>
                <a href="<?= APP_URL ?>/expenses/add.php" class="btn btn-sm btn-primary">
                    <i class="bi bi-plus-lg"></i> Add
                </a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($recentExpenses)): ?>
                    <p class="text-muted p-3 mb-0">No expenses logged yet.</p>
                <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($recentExpenses as $exp): ?>
                    <li class="list-group-item d-flex justify-content-between align-items-start">
                        <div>
                            <div class="fw-semibold"><?= e(ucfirst($exp['category'])) ?></div>
                            <div class="text-muted small"><?= e($exp['vendor'] ?? '') ?> · <?= e(date('M j', strtotime($exp['expense_date']))) ?></div>
                        </div>
                        <span class="badge bg-danger-subtle text-danger mt-1">$<?= number_format($exp['amount'], 2) ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
            <div class="card-footer bg-white">
                <a href="<?= APP_URL ?>/expenses/index.php" class="text-decoration-none small">View all expenses →</a>
            </div>
        </div>
    </div>
</div>

<!-- Lead follow-ups -->
<div class="row g-4 mt-1">
    <div class="col-12">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <strong>Lead Follow-ups (Overdue &amp; Next 7 Days)</strong>
                <a href="<?= APP_URL ?>/leads/add.php" class="btn btn-sm btn-primary"><i class="bi bi-plus-lg"></i> Add Lead</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($followUps)): ?>
                    <p class="text-muted p-3 mb-0">No follow-ups due.</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr><th>Follow-up</th><th>Lead</th><th>Service</th><th>Phone</th><th>Assigned</th><th></th></tr>
                        </thead>
                        <tbody>
                        <?php foreach ($followUps as $f): ?>
                            <?php
                            $cls = '';
                            if ($f['follow_up_date'] < date('Y-m-d')) $cls = 'text-danger fw-bold';
                            elseif ($f['follow_up_date'] === date('Y-m-d')) $cls = 'text-warning fw-bold';
                            ?>
                            <tr>
                                <td class="<?= $cls ?>"><?= e(date('M j', strtotime($f['follow_up_date']))) ?></td>
                                <td class="fw-semibold"><?= e($f['name']) ?></td>
                                <td><?= e($f['service']) ?></td>
                                <td><?= $f['phone'] ? '<a href="tel:' . e($f['phone']) . '">' . e($f['phone']) . '</a>' : '–' ?></td>
                                <td><?= e($f['assigned_name'] ?? '–') ?></td>
                                <td><a href="<?= APP_URL ?>/leads/view.php?id=<?= $f['id'] ?>" class="btn btn-sm btn-outline-secondary">View</a></td>
                            </tr>
                        <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
                <?php endif; ?>
            </div>
            <div class="card-footer bg-white">
                <a href="<?= APP_URL ?>/leads/index.php" class="text-decoration-none small">View all leads →</a>
            </div>
        </div>
    </div>
</div>

<?php include __DIR__ . '/layout_end.php'; ?>
