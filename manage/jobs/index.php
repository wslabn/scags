<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
$pageTitle = 'Jobs';

$db = getDB();

$status = $_GET['status'] ?? '';
$search = trim($_GET['q'] ?? '');

$where = [];
$params = [];

if ($status !== '') {
    $where[] = 'j.status = ?';
    $params[] = $status;
}
if ($search !== '') {
    $where[] = '(c.first_name LIKE ? OR c.last_name LIKE ? OR j.service_type LIKE ? OR l.name LIKE ? OR l.address LIKE ? OR l.city LIKE ?)';
    $like = '%' . $search . '%';
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
}

$whereSQL = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$stmt = $db->prepare("
    SELECT j.*, c.first_name, c.last_name, c.city, u.name AS assigned_name,
           l.name AS loc_name, l.city AS loc_city
    FROM jobs j
    JOIN customers c ON c.id = j.customer_id
    LEFT JOIN locations l ON l.id = j.location_id
    LEFT JOIN users u ON u.id = j.assigned_to
    $whereSQL
    ORDER BY j.scheduled_date DESC
");
$stmt->execute($params);
$jobs = $stmt->fetchAll();

$statusColors = [
    'scheduled'   => 'secondary',
    'in_progress' => 'warning',
    'complete'    => 'info',
    'invoiced'    => 'primary',
    'paid'        => 'success',
];

$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Jobs</h4>
    <a href="<?= APP_URL ?>/jobs/add.php" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Add Job
    </a>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">
        <form method="get" class="d-flex flex-wrap gap-2 align-items-center">
            <input type="text" name="q" class="form-control form-control-sm" style="max-width:220px"
                   placeholder="Search customer or service…" value="<?= e($search) ?>">
            <select name="status" class="form-select form-select-sm" style="max-width:160px">
                <option value="">All Statuses</option>
                <?php foreach (['scheduled','in_progress','complete','invoiced','paid'] as $s): ?>
                    <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>>
                        <?= ucwords(str_replace('_', ' ', $s)) ?>
                    </option>
                <?php endforeach; ?>
            </select>
            <button class="btn btn-sm btn-outline-secondary">Filter</button>
            <?php if ($status || $search): ?>
                <a href="?" class="btn btn-sm btn-outline-danger">Clear</a>
            <?php endif; ?>
        </form>
    </div>
    <div class="card-body p-0">
        <?php if (empty($jobs)): ?>
            <p class="text-muted p-3 mb-0">No jobs found.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Service</th>
                        <th>Price</th>
                        <th>Assigned To</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($jobs as $job): ?>
                    <tr>
                        <td><?= $job['scheduled_date'] ? e(date('M j, Y', strtotime($job['scheduled_date']))) : '–' ?></td>
                        <td>
                            <a href="<?= APP_URL ?>/customers/view.php?id=<?= $job['customer_id'] ?>" class="text-decoration-none">
                                <?= e(trim($job['first_name'] . ' ' . $job['last_name'])) ?>
                            </a>
                            <?php if ($job['loc_name']): ?>
                                <div class="small fw-semibold"><i class="bi bi-geo-alt"></i> <?= e($job['loc_name']) ?><?= $job['loc_city'] ? ' <span class="text-muted fw-normal">· ' . e($job['loc_city']) . '</span>' : '' ?></div>
                            <?php else: ?>
                                <div class="text-muted small"><?= e($job['city'] ?? '') ?></div>
                            <?php endif; ?>
                        </td>
                        <td><?= e($job['service_type']) ?></td>
                        <td><?= $job['price'] ? '$' . number_format($job['price'], 2) : '–' ?></td>
                        <td><?= e($job['assigned_name'] ?? '–') ?></td>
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
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>
