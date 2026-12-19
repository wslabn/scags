<?php
require_once __DIR__ . '/../auth.php';
requireLogin();

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$id]);
$customer = $stmt->fetch();

if (!$customer) {
    header('Location: ' . APP_URL . '/customers/index.php');
    exit;
}

$pageTitle = $customer['first_name'] . ' ' . $customer['last_name'];

// Job history
$stmt = $db->prepare("
    SELECT j.*, u.name AS assigned_name
    FROM jobs j
    LEFT JOIN users u ON u.id = j.assigned_to
    WHERE j.customer_id = ?
    ORDER BY j.scheduled_date DESC
");
$stmt->execute([$id]);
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
    <h4 class="mb-0"><?= e($customer['first_name'] . ' ' . $customer['last_name']) ?></h4>
    <div class="d-flex gap-2">
        <a href="<?= APP_URL ?>/jobs/add.php?customer_id=<?= $id ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg"></i> New Job
        </a>
        <a href="<?= APP_URL ?>/customers/edit.php?id=<?= $id ?>" class="btn btn-outline-secondary btn-sm">Edit</a>
        <a href="<?= APP_URL ?>/customers/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
    </div>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<div class="row g-4">
    <div class="col-md-4">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white"><strong>Contact Info</strong></div>
            <div class="card-body">
                <dl class="mb-0">
                    <dt class="text-muted small">Phone</dt>
                    <dd><?= e($customer['phone'] ?: '–') ?></dd>
                    <dt class="text-muted small">Email</dt>
                    <dd><?= e($customer['email'] ?: '–') ?></dd>
                    <dt class="text-muted small">Address</dt>
                    <dd>
                        <?php
                        $addr = array_filter([$customer['address'], $customer['city'], $customer['state'], $customer['zip']]);
                        echo $addr ? e(implode(', ', $addr)) : '–';
                        ?>
                    </dd>
                    <?php if ($customer['notes']): ?>
                    <dt class="text-muted small">Notes</dt>
                    <dd><?= nl2br(e($customer['notes'])) ?></dd>
                    <?php endif; ?>
                    <dt class="text-muted small">Customer Since</dt>
                    <dd><?= e(date('M j, Y', strtotime($customer['created_at']))) ?></dd>
                </dl>
            </div>
        </div>
    </div>

    <div class="col-md-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white"><strong>Job History</strong></div>
            <div class="card-body p-0">
                <?php if (empty($jobs)): ?>
                    <p class="text-muted p-3 mb-0">No jobs on record.</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Date</th>
                                <th>Service</th>
                                <th>Price</th>
                                <th>Assigned</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($jobs as $job): ?>
                            <tr>
                                <td><?= $job['scheduled_date'] ? e(date('M j, Y', strtotime($job['scheduled_date']))) : '–' ?></td>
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
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>
