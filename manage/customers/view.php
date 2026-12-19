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

$pageTitle = $customer['first_name'] . ($customer['type'] === 'residential' ? ' ' . $customer['last_name'] : '');
$isCommercial = $customer['type'] === 'commercial';

// Job history
$stmt = $db->prepare("
    SELECT j.*, u.name AS assigned_name, l.name AS location_name
    FROM jobs j
    LEFT JOIN users u ON u.id = j.assigned_to
    LEFT JOIN locations l ON l.id = j.location_id
    WHERE j.customer_id = ?
    ORDER BY j.scheduled_date DESC, j.start_time DESC
");
$stmt->execute([$id]);
$jobs = $stmt->fetchAll();

// Locations (commercial only)
$locations = [];
if ($isCommercial) {
    $lstmt = $db->prepare("SELECT * FROM locations WHERE customer_id = ? ORDER BY name");
    $lstmt->execute([$id]);
    $locations = $lstmt->fetchAll();
}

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
    <div>
        <h4 class="mb-0">
            <?= e($pageTitle) ?>
            <span class="badge bg-<?= $isCommercial ? 'primary' : 'secondary' ?> ms-1" style="font-size:0.65em;vertical-align:middle">
                <?= $isCommercial ? 'Commercial' : 'Residential' ?>
            </span>
        </h4>
    </div>
    <div class="d-flex gap-2">
        <a href="<?= APP_URL ?>/jobs/add.php?customer_id=<?= $id ?>" class="btn btn-primary btn-sm">
            <i class="bi bi-plus-lg"></i> New Job
        </a>
        <?php if ($isCommercial): ?>
        <a href="<?= APP_URL ?>/customers/locations.php?customer_id=<?= $id ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-geo-alt"></i> Locations
        </a>
        <?php endif; ?>
        <a href="<?= APP_URL ?>/customers/edit.php?id=<?= $id ?>" class="btn btn-outline-secondary btn-sm">Edit</a>
        <a href="<?= APP_URL ?>/customers/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
    </div>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<div class="row g-4">
    <!-- Contact info -->
    <div class="col-md-4">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-header bg-white"><strong>Contact Info</strong></div>
            <div class="card-body">
                <dl class="mb-0">
                    <dt class="text-muted small">Phone</dt>
                    <dd><?= $customer['phone'] ? '<a href="tel:' . e($customer['phone']) . '">' . e($customer['phone']) . '</a>' : '–' ?></dd>
                    <dt class="text-muted small">Email</dt>
                    <dd><?= $customer['email'] ? '<a href="mailto:' . e($customer['email']) . '">' . e($customer['email']) . '</a>' : '–' ?></dd>
                    <dt class="text-muted small"><?= $isCommercial ? 'Billing Address' : 'Address' ?></dt>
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

        <!-- Locations summary (commercial) -->
        <?php if ($isCommercial): ?>
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <strong>Locations</strong>
                <a href="<?= APP_URL ?>/customers/locations.php?customer_id=<?= $id ?>" class="btn btn-sm btn-outline-primary">Manage</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($locations)): ?>
                    <p class="text-muted p-3 mb-0 small">No locations yet. <a href="<?= APP_URL ?>/customers/locations.php?customer_id=<?= $id ?>">Add one →</a></p>
                <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($locations as $loc): ?>
                    <li class="list-group-item py-2">
                        <div class="fw-semibold small"><?= e($loc['name']) ?></div>
                        <?php if ($loc['address']): ?>
                            <div class="text-muted" style="font-size:12px"><?= e($loc['address'] . ($loc['city'] ? ', ' . $loc['city'] : '')) ?></div>
                        <?php endif; ?>
                        <?php if ($loc['contact_name']): ?>
                            <div class="text-muted" style="font-size:12px"><?= e($loc['contact_name']) ?><?= $loc['billing_contact'] ? ' <span class="badge bg-success" style="font-size:10px">billing</span>' : '' ?></div>
                        <?php endif; ?>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
        <?php endif; ?>
    </div>

    <!-- Job history -->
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
                                <th>Time</th>
                                <?php if ($isCommercial): ?><th>Location</th><?php endif; ?>
                                <th>Service</th>
                                <th>Price</th>
                                <th>Status</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($jobs as $job): ?>
                            <tr>
                                <td><?= $job['scheduled_date'] ? e(date('M j, Y', strtotime($job['scheduled_date']))) : '–' ?></td>
                                <td><?= $job['start_time'] ? e(date('g:i A', strtotime($job['start_time']))) : '–' ?></td>
                                <?php if ($isCommercial): ?>
                                <td><?= e($job['location_name'] ?? '–') ?></td>
                                <?php endif; ?>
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
        </div>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>
