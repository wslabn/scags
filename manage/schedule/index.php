<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
require_once __DIR__ . '/../lib/icons.php';
$extraHead = iconStylesheetTags(['fa'], APP_URL . '/assets/vendor');
$pageTitle = 'Master Schedule';

$db = getDB();

// Filters
$from     = $_GET['from']    ?? date('Y-m-d');
$to       = $_GET['to']      ?? date('Y-m-d', strtotime('+30 days'));
$userId   = (int)($_GET['user_id'] ?? 0);
$statusF  = $_GET['status']  ?? '';

$where  = ['j.scheduled_date BETWEEN ? AND ?'];
$params = [$from, $to];

if ($userId) {
    $where[] = '(j.assigned_to = ? OR EXISTS (SELECT 1 FROM job_crew jc WHERE jc.job_id = j.id AND jc.user_id = ?))';
    $params[] = $userId;
    $params[] = $userId;
}
if ($statusF) {
    $where[] = 'j.status = ?';
    $params[] = $statusF;
}

$whereSQL = 'WHERE ' . implode(' AND ', $where);

$stmt = $db->prepare("
    SELECT j.*, c.first_name, c.last_name, c.type AS ctype,
           s.name AS service_name, s.icon AS service_icon,
           l.name AS loc_name, l.address AS loc_address, l.city AS loc_city,
           u.name AS lead_name
    FROM jobs j
    JOIN customers c ON c.id = j.customer_id
    LEFT JOIN services s ON s.id = j.service_id
    LEFT JOIN locations l ON l.id = j.location_id
    LEFT JOIN users u ON u.id = j.assigned_to
    $whereSQL
    ORDER BY j.scheduled_date ASC, j.start_time ASC
");
$stmt->execute($params);
$jobs = $stmt->fetchAll();

// Load crew for each job
$crewMap = [];
if ($jobs) {
    $jobIds = array_column($jobs, 'id');
    $in     = implode(',', array_fill(0, count($jobIds), '?'));
    $cstmt  = $db->prepare("SELECT jc.job_id, u.name FROM job_crew jc JOIN users u ON u.id = jc.user_id WHERE jc.job_id IN ($in) ORDER BY jc.is_lead DESC, u.name");
    $cstmt->execute($jobIds);
    foreach ($cstmt->fetchAll() as $row) {
        $crewMap[$row['job_id']][] = $row['name'];
    }
}

$allUsers = $db->query("SELECT id, name FROM users WHERE active = 1 ORDER BY name")->fetchAll();

$statusColors = [
    'scheduled'   => 'secondary',
    'in_progress' => 'warning',
    'complete'    => 'info',
    'invoiced'    => 'primary',
    'paid'        => 'success',
];

// Lead follow-ups in the same date range (hidden when filtering by job status)
$followUps = [];
if (!$statusF) {
    $fw = ["l.follow_up_date BETWEEN ? AND ?", "l.status NOT IN ('won','lost')"];
    $fp = [$from, $to];
    if ($userId) { $fw[] = 'l.assigned_to = ?'; $fp[] = $userId; }
    $fstmt = $db->prepare("SELECT l.id, l.name, l.phone, l.service, l.follow_up_date, u.name AS assigned_name
        FROM leads l LEFT JOIN users u ON u.id = l.assigned_to
        WHERE " . implode(' AND ', $fw) . " ORDER BY l.name");
    $fstmt->execute($fp);
    foreach ($fstmt->fetchAll() as $f) $followUps[$f['follow_up_date']][] = $f;
}

// Group jobs by date
$byDate = [];
foreach ($jobs as $job) {
    $byDate[$job['scheduled_date']][] = $job;
}

$allDates = array_unique(array_merge(array_keys($byDate), array_keys($followUps)));
sort($allDates);

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Master Schedule</h4>
    <a href="<?= APP_URL ?>/jobs/add.php" class="btn btn-primary btn-sm">
        <i class="bi bi-plus-lg"></i> Add Job
    </a>
</div>

<!-- Filters -->
<div class="card border-0 shadow-sm mb-4">
    <div class="card-body py-2">
        <form method="get" class="d-flex flex-wrap gap-2 align-items-center">
            <div class="d-flex align-items-center gap-1">
                <label class="small text-muted mb-0">From</label>
                <input type="date" name="from" class="form-control form-control-sm" value="<?= e($from) ?>" style="width:150px">
            </div>
            <div class="d-flex align-items-center gap-1">
                <label class="small text-muted mb-0">To</label>
                <input type="date" name="to" class="form-control form-control-sm" value="<?= e($to) ?>" style="width:150px">
            </div>
            <select name="user_id" class="form-select form-select-sm" style="max-width:160px">
                <option value="">All Employees</option>
                <?php foreach ($allUsers as $u): ?>
                    <option value="<?= $u['id'] ?>" <?= $userId === $u['id'] ? 'selected' : '' ?>><?= e($u['name']) ?></option>
                <?php endforeach; ?>
            </select>
            <select name="status" class="form-select form-select-sm" style="max-width:150px">
                <option value="">All Statuses</option>
                <?php foreach (['scheduled','in_progress','complete','invoiced','paid'] as $s): ?>
                    <option value="<?= $s ?>" <?= $statusF === $s ? 'selected' : '' ?>><?= ucwords(str_replace('_',' ',$s)) ?></option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-outline-secondary">Apply</button>
            <a href="?" class="btn btn-sm btn-outline-danger">Reset</a>
        </form>
    </div>
</div>

<?php if (empty($allDates)): ?>
    <div class="card border-0 shadow-sm">
        <p class="text-muted p-4 mb-0">No jobs or follow-ups scheduled for this period.</p>
    </div>
<?php else: ?>
    <?php foreach ($allDates as $date): ?>
    <?php $dayJobs = $byDate[$date] ?? []; $dayFollowUps = $followUps[$date] ?? []; ?>
    <div class="mb-4">
        <div class="d-flex align-items-center gap-2 mb-2">
            <h6 class="mb-0 fw-bold"><?= e(date('l, F j, Y', strtotime($date))) ?></h6>
            <?php if ($dayJobs): ?><span class="badge bg-secondary"><?= count($dayJobs) ?> job<?= count($dayJobs) > 1 ? 's' : '' ?></span><?php endif; ?>
            <?php if ($dayFollowUps): ?><span class="badge bg-warning text-dark"><?= count($dayFollowUps) ?> follow-up<?= count($dayFollowUps) > 1 ? 's' : '' ?></span><?php endif; ?>
        </div>
        <?php if ($dayJobs): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Time</th>
                                <th>Customer</th>
                                <th>Location / Address</th>
                                <th>Service</th>
                                <th>Crew</th>
                                <th>Price</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($dayJobs as $job): ?>
                            <?php
                            $customerName = $job['ctype'] === 'commercial'
                                ? $job['first_name']
                                : $job['first_name'] . ' ' . $job['last_name'];
                            $address = $job['loc_address']
                                ? $job['loc_address'] . ($job['loc_city'] ? ', ' . $job['loc_city'] : '')
                                : '';
                            $crew = $crewMap[$job['id']] ?? [];
                            ?>
                            <tr>
                                <td class="fw-semibold text-nowrap">
                                    <?= $job['start_time'] ? e(date('g:i A', strtotime($job['start_time']))) : '—' ?>
                                </td>
                                <td>
                                    <a href="<?= APP_URL ?>/customers/view.php?id=<?= $job['customer_id'] ?>" class="text-decoration-none fw-semibold">
                                        <?= e($customerName) ?>
                                    </a>
                                </td>
                                <td>
                                    <?= $job['loc_name'] ? '<div class="fw-semibold small">' . e($job['loc_name']) . '</div>' : '' ?>
                                    <div class="text-muted small"><?= e($address ?: '—') ?></div>
                                </td>
                                <td>
                                    <?= e($job['job_name'] ?: ($job['service_name'] ?? $job['service_type'])) ?>
                                    <div class="text-muted small"><?= renderServiceIcon($job['service_icon'] ?? '') ?> <?= e($job['service_name'] ?? '') ?></div>
                                </td>
                                <td>
                                    <?php if ($crew): ?>
                                        <div class="small"><?= e(implode(', ', $crew)) ?></div>
                                    <?php else: ?>
                                        <span class="text-muted">—</span>
                                    <?php endif; ?>
                                </td>
                                <td><?= $job['price'] ? '$' . number_format($job['price'], 2) : '—' ?></td>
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
            </div>
        </div>
        <?php endif; ?>
        <?php foreach ($dayFollowUps as $f): ?>
        <div class="card border-0 shadow-sm mt-2 border-start border-warning border-3">
            <div class="card-body py-2 d-flex justify-content-between align-items-center">
                <div>
                    <i class="bi bi-telephone-outbound text-warning me-1"></i>
                    <strong>Follow up: <?= e($f['name']) ?></strong>
                    <span class="text-muted small">· <?= e($f['service']) ?><?= $f['assigned_name'] ? ' · ' . e($f['assigned_name']) : '' ?></span>
                    <?php if ($f['phone']): ?> · <a href="tel:<?= e($f['phone']) ?>" class="small"><?= e($f['phone']) ?></a><?php endif; ?>
                </div>
                <a href="<?= APP_URL ?>/leads/view.php?id=<?= $f['id'] ?>" class="btn btn-sm btn-outline-secondary">View Lead</a>
            </div>
        </div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php include __DIR__ . '/../layout_end.php'; ?>
