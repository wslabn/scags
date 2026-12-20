<?php
require_once __DIR__ . '/../auth.php';
requireLogin();

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT l.*, u.name AS assigned_name FROM leads l LEFT JOIN users u ON u.id = l.assigned_to WHERE l.id = ?");
$stmt->execute([$id]);
$lead = $stmt->fetch();

if (!$lead) {
    header('Location: ' . APP_URL . '/leads/index.php');
    exit;
}

$pageTitle  = 'Lead: ' . $lead['name'];
$users      = $db->query("SELECT id, name FROM users WHERE active = 1 ORDER BY name")->fetchAll();

$statusColors = [
    'new'       => 'info',
    'contacted' => 'warning',
    'quoted'    => 'primary',
    'won'       => 'success',
    'lost'      => 'secondary',
];

// Delete handler (admin only)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['delete_lead']) && isAdmin()) {
    $db->prepare("DELETE FROM leads WHERE id = ?")->execute([$id]);
    flash('success', 'Lead deleted.');
    header('Location: ' . APP_URL . '/leads/index.php');
    exit;
}

// Update handler
if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['convert']) && !isset($_POST['delete_lead'])) {
    $db->prepare("
        UPDATE leads SET name=?,phone=?,email=?,address=?,service=?,property_type=?,
        est_value=?,follow_up_date=?,assigned_to=?,notes=?,status=? WHERE id=?
    ")->execute([
        trim($_POST['name'] ?? ''),
        trim($_POST['phone'] ?? ''),
        trim($_POST['email'] ?? ''),
        trim($_POST['address'] ?? ''),
        trim($_POST['service'] ?? ''),
        $_POST['property_type'] ?? 'residential',
        $_POST['est_value'] !== '' ? (float)$_POST['est_value'] : null,
        $_POST['follow_up_date'] ?: null,
        $_POST['assigned_to'] !== '' ? (int)$_POST['assigned_to'] : null,
        trim($_POST['notes'] ?? ''),
        $_POST['status'] ?? 'new',
        $id,
    ]);
    flash('success', 'Lead updated.');
    header('Location: ' . APP_URL . '/leads/view.php?id=' . $id);
    exit;
}

$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><?= e($lead['name']) ?></h4>
    <div class="d-flex gap-2">
        <?php if (!in_array($lead['status'], ['won','lost'])): ?>
            <button class="btn btn-success btn-sm" data-bs-toggle="modal" data-bs-target="#convertModal">
                <i class="bi bi-person-check"></i> Convert to Customer
            </button>
        <?php endif; ?>
        <?php if (isAdmin()): ?>
            <form method="post" onsubmit="return confirm('Delete this lead? This cannot be undone.')">
                <button type="submit" name="delete_lead" value="1" class="btn btn-outline-danger btn-sm">
                    <i class="bi bi-trash"></i> Delete
                </button>
            </form>
        <?php endif; ?>
        <a href="<?= APP_URL ?>/leads/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
    </div>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<div class="row g-4">
    <!-- Lead details & edit -->
    <div class="col-lg-8">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white d-flex justify-content-between align-items-center">
                <strong>Lead Details</strong>
                <span class="badge bg-<?= $statusColors[$lead['status']] ?? 'secondary' ?> fs-6">
                    <?= e(ucfirst($lead['status'])) ?>
                </span>
            </div>
            <div class="card-body">
                <form method="post" novalidate>
                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label">Full Name</label>
                            <input type="text" name="name" class="form-control" value="<?= e($lead['name']) ?>" required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Phone</label>
                            <input type="text" name="phone" class="form-control" value="<?= e($lead['phone']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Email</label>
                            <input type="email" name="email" class="form-control" value="<?= e($lead['email'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Property Address</label>
                            <input type="text" name="address" class="form-control" value="<?= e($lead['address'] ?? '') ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Service Requested</label>
                            <input type="text" name="service" class="form-control" value="<?= e($lead['service']) ?>">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Property Type</label>
                            <select name="property_type" class="form-select">
                                <option value="residential" <?= $lead['property_type'] === 'residential' ? 'selected' : '' ?>>Residential</option>
                                <option value="commercial"  <?= $lead['property_type'] === 'commercial'  ? 'selected' : '' ?>>Commercial</option>
                            </select>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Estimated Value ($)</label>
                            <input type="number" name="est_value" class="form-control" step="0.01" min="0"
                                   value="<?= $lead['est_value'] !== null ? e($lead['est_value']) : '' ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Follow-up Date</label>
                            <input type="date" name="follow_up_date" class="form-control"
                                   value="<?= e($lead['follow_up_date'] ?? '') ?>">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Status</label>
                            <select name="status" class="form-select">
                                <?php foreach (['new','contacted','quoted','won','lost'] as $s): ?>
                                    <option value="<?= $s ?>" <?= $lead['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Assigned To</label>
                            <select name="assigned_to" class="form-select">
                                <option value="">— Unassigned —</option>
                                <?php foreach ($users as $u): ?>
                                    <option value="<?= $u['id'] ?>" <?= (int)$lead['assigned_to'] === $u['id'] ? 'selected' : '' ?>>
                                        <?= e($u['name']) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Notes</label>
                            <textarea name="notes" class="form-control" rows="4"><?= e($lead['notes'] ?? '') ?></textarea>
                        </div>
                        <div class="col-12">
                            <button type="submit" class="btn btn-primary">Save Changes</button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Sidebar -->
    <div class="col-lg-4">
        <div class="card border-0 shadow-sm mb-3">
            <div class="card-body">
                <h6 class="fw-bold mb-3">Quick Actions</h6>
                <div class="d-grid gap-2">
                    <?php if ($lead['phone']): ?>
                        <a href="tel:<?= e($lead['phone']) ?>" class="btn btn-success">
                            <i class="bi bi-telephone"></i> Call <?= e($lead['phone']) ?>
                        </a>
                    <?php endif; ?>
                    <?php if ($lead['email']): ?>
                        <a href="mailto:<?= e($lead['email']) ?>" class="btn btn-outline-primary">
                            <i class="bi bi-envelope"></i> Email
                        </a>
                    <?php endif; ?>
                    <?php if (!in_array($lead['status'], ['won','lost'])): ?>
                        <button class="btn btn-outline-success" data-bs-toggle="modal" data-bs-target="#convertModal">
                            <i class="bi bi-person-check"></i> Convert to Customer
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="card border-0 shadow-sm">
            <div class="card-body">
                <h6 class="fw-bold mb-3">Timeline</h6>
                <ul class="list-unstyled mb-0">
                    <li class="d-flex gap-2 mb-2">
                        <span class="badge bg-info mt-1">1</span>
                        <div>
                            <div class="fw-semibold small">Lead Created</div>
                            <div class="text-muted" style="font-size:12px"><?= e(date('M j, Y g:i A', strtotime($lead['created_at']))) ?></div>
                        </div>
                    </li>
                    <?php if ($lead['inquiry_id']): ?>
                    <li class="d-flex gap-2 mb-2">
                        <span class="badge bg-secondary mt-1">0</span>
                        <div>
                            <div class="fw-semibold small">From Website Inquiry</div>
                            <div class="text-muted" style="font-size:12px">
                                <a href="<?= APP_URL ?>/inquiries/view.php?id=<?= $lead['inquiry_id'] ?>">View original inquiry</a>
                            </div>
                        </div>
                    </li>
                    <?php endif; ?>
                    <?php if ($lead['customer_id']): ?>
                    <li class="d-flex gap-2 mb-2">
                        <span class="badge bg-success mt-1">✓</span>
                        <div>
                            <div class="fw-semibold small">Converted to Customer</div>
                            <div class="text-muted" style="font-size:12px">
                                <a href="<?= APP_URL ?>/customers/view.php?id=<?= $lead['customer_id'] ?>">View customer</a>
                            </div>
                        </div>
                    </li>
                    <?php endif; ?>
                </ul>
            </div>
        </div>
    </div>
</div>

<!-- Convert to Customer Modal -->
<?php if (!in_array($lead['status'], ['won','lost'])): ?>
<div class="modal fade" id="convertModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Convert to Customer</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="mb-1">This will create a customer record for <strong><?= e($lead['name']) ?></strong>.</p>
                <p class="text-muted small">Would you like to create a job at the same time?</p>
            </div>
            <div class="modal-footer gap-2 justify-content-center">
                <a href="<?= APP_URL ?>/leads/convert.php?id=<?= $id ?>&job=1"
                   class="btn btn-primary">
                    <i class="bi bi-person-check"></i> Convert &amp; Create Job
                </a>
                <a href="<?= APP_URL ?>/leads/convert.php?id=<?= $id ?>&job=0"
                   class="btn btn-outline-secondary">
                    Convert Only
                </a>
            </div>
        </div>
    </div>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout_end.php'; ?>
