<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/invoices.php';
require_once __DIR__ . '/../lib/siteentries.php';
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

// Locations (any customer can have more than one service location)
$lstmt = $db->prepare("SELECT * FROM locations WHERE customer_id = ? ORDER BY name");
$lstmt->execute([$id]);
$locations = $lstmt->fetchAll();

$siteCounts = siteEntryCountsForCustomer($db, $id);

// Invoices (admin only)
$invoices = [];
if (isAdmin()) {
    $istmt = $db->prepare("SELECT * FROM invoices WHERE customer_id = ? ORDER BY issue_date DESC, id DESC");
    $istmt->execute([$id]);
    $invoices = $istmt->fetchAll();
}

$unbilled = ['n' => 0, 'total' => 0];
if (isAdmin()) {
    $ustmt = $db->prepare("SELECT COUNT(*) AS n, COALESCE(SUM(j.price),0) AS total FROM jobs j
                           WHERE j.customer_id = ? AND j.status = 'complete'
                             AND NOT EXISTS (SELECT 1 FROM invoice_items ii WHERE ii.job_id = j.id)");
    $ustmt->execute([$id]);
    $unbilled = $ustmt->fetch();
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
        <a href="<?= APP_URL ?>/customers/locations.php?customer_id=<?= $id ?>" class="btn btn-outline-secondary btn-sm">
            <i class="bi bi-geo-alt"></i> Locations
        </a>
        <?php if (isAdmin()): ?>
        <a href="<?= APP_URL ?>/invoices/add.php?customer_id=<?= $id ?>" class="btn btn-outline-primary btn-sm">
            <i class="bi bi-file-earmark-text"></i> New Invoice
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

        <!-- Locations summary -->
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <strong>Locations</strong>
                <a href="<?= APP_URL ?>/customers/locations.php?customer_id=<?= $id ?>" class="btn btn-sm btn-outline-primary">Manage</a>
            </div>
            <div class="card-body p-0">
                <?php if (empty($locations)): ?>
                    <p class="text-muted p-3 mb-0 small">No locations yet. Add one for each property or site this customer has. <a href="<?= APP_URL ?>/customers/locations.php?customer_id=<?= $id ?>">Add one →</a></p>
                    <?php $sc = $siteCounts[0] ?? ['total' => 0, 'damage' => 0]; ?>
                    <div class="px-3 pb-3"><a href="<?= APP_URL ?>/customers/site_log.php?customer_id=<?= $id ?>" class="small text-decoration-none">
                        <i class="bi bi-camera"></i> Notes &amp; photos (<?= (int)$sc['total'] ?>)<?= $sc['damage'] ? ' <span class="badge bg-danger">' . (int)$sc['damage'] . ' damage</span>' : '' ?></a></div>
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
                        <?php $sc = $siteCounts[(int)$loc['id']] ?? ['total' => 0, 'damage' => 0]; ?>
                        <a href="<?= APP_URL ?>/customers/site_log.php?location_id=<?= (int)$loc['id'] ?>" class="small text-decoration-none">
                            <i class="bi bi-camera"></i> Notes &amp; photos (<?= (int)$sc['total'] ?>)<?= $sc['damage'] ? ' <span class="badge bg-danger">' . (int)$sc['damage'] . ' damage</span>' : '' ?>
                        </a>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <?php if (isAdmin()): ?>
    <!-- Invoices -->
    <div class="col-md-4 order-md-3">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <strong>Invoices</strong>
                <a href="<?= APP_URL ?>/invoices/add.php?customer_id=<?= $id ?>" class="btn btn-sm btn-outline-primary">New</a>
            </div>
            <div class="card-body p-0">
                <?php if ((int)$unbilled['n'] > 0): ?>
                    <div class="p-3 border-bottom bg-primary-subtle small">
                        <i class="bi bi-inbox-fill"></i> <strong>Ready to bill:</strong>
                        <?= (int)$unbilled['n'] ?> completed job<?= (int)$unbilled['n'] === 1 ? '' : 's' ?> (<?= e(money($unbilled['total'])) ?>)
                        <a href="<?= APP_URL ?>/invoices/add.php?customer_id=<?= $id ?>" class="fw-semibold ms-1">Invoice them →</a>
                    </div>
                <?php endif; ?>
                <?php if (empty($invoices)): ?>
                    <p class="text-muted p-3 mb-0 small">No invoices yet.</p>
                <?php else: ?>
                <ul class="list-group list-group-flush">
                    <?php foreach ($invoices as $inv): [$ilabel, $icolor] = invoiceStatusBadge($inv); ?>
                    <li class="list-group-item py-2 d-flex justify-content-between align-items-center">
                        <div>
                            <a href="<?= APP_URL ?>/invoices/view.php?id=<?= (int)$inv['id'] ?>" class="fw-semibold small text-decoration-none"><?= e($inv['invoice_number']) ?></a>
                            <div class="text-muted" style="font-size:12px"><?= e(date('M j, Y', strtotime($inv['issue_date']))) ?> · <?= e(money($inv['total'])) ?></div>
                        </div>
                        <span class="badge bg-<?= $icolor ?>"><?= e($ilabel) ?></span>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
            </div>
        </div>
    </div>
    <?php endif; ?>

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
                                <?php if ($locations): ?><th>Location</th><?php endif; ?>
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
                                <?php if ($locations): ?>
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
