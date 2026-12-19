<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
$pageTitle = 'My Schedule';

$db   = getDB();
$user = currentUser();

// Date range — default to next 30 days
$from = $_GET['from'] ?? date('Y-m-d');
$to   = $_GET['to']   ?? date('Y-m-d', strtotime('+30 days'));

$stmt = $db->prepare("
    SELECT j.*, c.first_name, c.last_name, c.type AS ctype, c.address AS c_address, c.city AS c_city,
           l.name AS loc_name, l.address AS loc_address, l.city AS loc_city,
           l.contact_name, l.contact_phone
    FROM jobs j
    JOIN customers c ON c.id = j.customer_id
    LEFT JOIN locations l ON l.id = j.location_id
    WHERE j.scheduled_date BETWEEN ? AND ?
    AND (
        j.assigned_to = ?
        OR EXISTS (SELECT 1 FROM job_crew jc WHERE jc.job_id = j.id AND jc.user_id = ?)
    )
    AND j.status NOT IN ('paid')
    ORDER BY j.scheduled_date ASC, j.start_time ASC
");
$stmt->execute([$from, $to, $user['id'], $user['id']]);
$jobs = $stmt->fetchAll();

// Load crew for each job
$crewMap = [];
if ($jobs) {
    $jobIds = array_column($jobs, 'id');
    $in     = implode(',', array_fill(0, count($jobIds), '?'));
    $cstmt  = $db->prepare("SELECT jc.job_id, u.name, jc.is_lead FROM job_crew jc JOIN users u ON u.id = jc.user_id WHERE jc.job_id IN ($in) ORDER BY jc.is_lead DESC, u.name");
    $cstmt->execute($jobIds);
    foreach ($cstmt->fetchAll() as $row) {
        $crewMap[$row['job_id']][] = $row['name'] . ($row['is_lead'] ? ' ★' : '');
    }
}

$statusColors = [
    'scheduled'   => 'secondary',
    'in_progress' => 'warning',
    'complete'    => 'info',
    'invoiced'    => 'primary',
];

// Group by date
$byDate = [];
foreach ($jobs as $job) {
    $byDate[$job['scheduled_date']][] = $job;
}

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">My Schedule</h4>
</div>

<!-- Date range filter -->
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
            <button class="btn btn-sm btn-outline-secondary">Apply</button>
            <a href="?" class="btn btn-sm btn-outline-danger">Reset</a>
        </form>
    </div>
</div>

<?php if (empty($byDate)): ?>
    <div class="card border-0 shadow-sm">
        <p class="text-muted p-4 mb-0">No jobs scheduled for you in this period.</p>
    </div>
<?php else: ?>
    <?php foreach ($byDate as $date => $dayJobs): ?>
    <div class="mb-4">
        <h6 class="fw-bold mb-2"><?= e(date('l, F j, Y', strtotime($date))) ?></h6>
        <?php foreach ($dayJobs as $job): ?>
            <?php
            $isCommercial = $job['ctype'] === 'commercial';
            $customerName = $isCommercial ? $job['first_name'] : $job['first_name'] . ' ' . $job['last_name'];
            $address = $job['loc_address']
                ? $job['loc_address'] . ($job['loc_city'] ? ', ' . $job['loc_city'] : '')
                : ($job['c_address'] ? $job['c_address'] . ($job['c_city'] ? ', ' . $job['c_city'] : '') : '');
            $crew = $crewMap[$job['id']] ?? [];
            ?>
            <div class="card border-0 shadow-sm mb-2">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="d-flex align-items-center gap-2 mb-1">
                                <span class="fw-bold fs-6">
                                    <?= $job['start_time'] ? e(date('g:i A', strtotime($job['start_time']))) : 'Time TBD' ?>
                                </span>
                                <span class="badge bg-<?= $statusColors[$job['status']] ?? 'secondary' ?>">
                                    <?= e(str_replace('_', ' ', $job['status'])) ?>
                                </span>
                            </div>
                            <div class="fw-semibold"><?= e($job['service_type']) ?></div>
                            <div class="text-muted small"><?= e($customerName) ?><?= $job['loc_name'] ? ' — ' . e($job['loc_name']) : '' ?></div>
                            <?php if ($address): ?>
                                <div class="mt-1">
                                    <a href="https://maps.google.com/?q=<?= urlencode($address) ?>" target="_blank"
                                       class="text-decoration-none small">
                                        <i class="bi bi-geo-alt"></i> <?= e($address) ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                            <?php if ($job['contact_name'] || $job['contact_phone']): ?>
                                <div class="text-muted small mt-1">
                                    Contact: <?= e($job['contact_name'] ?? '') ?>
                                    <?= $job['contact_phone'] ? ' · <a href="tel:' . e($job['contact_phone']) . '">' . e($job['contact_phone']) . '</a>' : '' ?>
                                </div>
                            <?php endif; ?>
                            <?php if ($crew): ?>
                                <div class="text-muted small mt-1">Crew: <?= e(implode(', ', $crew)) ?></div>
                            <?php endif; ?>
                            <?php if ($job['notes']): ?>
                                <div class="mt-2 p-2 bg-light rounded small"><?= nl2br(e($job['notes'])) ?></div>
                            <?php endif; ?>
                        </div>
                        <?php if (isAdmin()): ?>
                        <a href="<?= APP_URL ?>/jobs/edit.php?id=<?= $job['id'] ?>" class="btn btn-sm btn-outline-secondary ms-2">Edit</a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
    <?php endforeach; ?>
<?php endif; ?>

<?php include __DIR__ . '/../layout_end.php'; ?>
