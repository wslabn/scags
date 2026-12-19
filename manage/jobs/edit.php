<?php
require_once __DIR__ . '/../auth.php';
requireLogin();

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT * FROM jobs WHERE id = ?");
$stmt->execute([$id]);
$job = $stmt->fetch();

if (!$job) {
    header('Location: ' . APP_URL . '/jobs/index.php');
    exit;
}

$pageTitle = 'Edit Job';
$customers    = $db->query("SELECT id, first_name, last_name FROM customers ORDER BY last_name, first_name")->fetchAll();
$users        = $db->query("SELECT id, name FROM users WHERE active = 1 ORDER BY name")->fetchAll();
$serviceTypes = ['House Wash','Driveway/Concrete','Roof Wash','Deck/Fence','Gutter Cleaning','Fleet Wash','Other'];

// Determine if saved service matches a standard type
$isCustom = !in_array($job['service_type'], $serviceTypes, true);

$errors = [];
$fields = $job;
$fields['custom_service'] = $isCustom ? $job['service_type'] : '';
$fields['service_type']   = $isCustom ? 'Other' : $job['service_type'];

// Delete handler
if (isset($_POST['delete_job']) && isAdmin()) {
    $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$id]);
    flash('success', 'Job deleted.');
    header('Location: ' . APP_URL . '/jobs/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_job'])) {
    $fields['customer_id']    = (int)($_POST['customer_id'] ?? 0);
    $fields['assigned_to']    = $_POST['assigned_to'] !== '' ? (int)$_POST['assigned_to'] : null;
    $fields['service_type']   = trim($_POST['service_type'] ?? '');
    $fields['custom_service'] = trim($_POST['custom_service'] ?? '');
    $fields['scheduled_date'] = trim($_POST['scheduled_date'] ?? '');
    $fields['status']         = $_POST['status'] ?? 'scheduled';
    $fields['price']          = $_POST['price'] !== '' ? (float)$_POST['price'] : null;
    $fields['notes']          = trim($_POST['notes'] ?? '');

    $serviceToSave = $fields['service_type'] === 'Other' ? $fields['custom_service'] : $fields['service_type'];

    if (!$fields['customer_id']) $errors[] = 'Please select a customer.';
    if ($serviceToSave === '')   $errors[] = 'Service type is required.';

    if (empty($errors)) {
        $stmt = $db->prepare("UPDATE jobs SET customer_id=?,assigned_to=?,service_type=?,scheduled_date=?,status=?,price=?,notes=? WHERE id=?");
        $stmt->execute([
            $fields['customer_id'],
            $fields['assigned_to'],
            $serviceToSave,
            $fields['scheduled_date'] ?: null,
            $fields['status'],
            $fields['price'],
            $fields['notes'],
            $id,
        ]);
        flash('success', 'Job updated successfully.');
        header('Location: ' . APP_URL . '/jobs/index.php');
        exit;
    }
}

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Edit Job</h4>
    <a href="<?= APP_URL ?>/jobs/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <form method="post" novalidate>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Customer <span class="text-danger">*</span></label>
                    <select name="customer_id" class="form-select" required>
                        <option value="">— Select Customer —</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= $c['id'] ?>" <?= (int)$fields['customer_id'] === $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['last_name'] . ', ' . $c['first_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Assigned To</label>
                    <select name="assigned_to" class="form-select">
                        <option value="">— Unassigned —</option>
                        <?php foreach ($users as $u): ?>
                            <option value="<?= $u['id'] ?>" <?= (int)$fields['assigned_to'] === $u['id'] ? 'selected' : '' ?>>
                                <?= e($u['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Service Type <span class="text-danger">*</span></label>
                    <select name="service_type" class="form-select" id="serviceTypeSelect">
                        <option value="">— Select Service —</option>
                        <?php foreach ($serviceTypes as $st): ?>
                            <option value="<?= e($st) ?>" <?= $fields['service_type'] === $st ? 'selected' : '' ?>>
                                <?= e($st) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6" id="customServiceWrap" style="<?= $fields['service_type'] === 'Other' ? '' : 'display:none' ?>">
                    <label class="form-label">Custom Service Description</label>
                    <input type="text" name="custom_service" class="form-control" value="<?= e($fields['custom_service']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Scheduled Date</label>
                    <input type="date" name="scheduled_date" class="form-control" value="<?= e($fields['scheduled_date'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Price ($)</label>
                    <input type="number" name="price" class="form-control" step="0.01" min="0"
                           value="<?= $fields['price'] !== null ? e($fields['price']) : '' ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <?php foreach (['scheduled','in_progress','complete','invoiced','paid'] as $s): ?>
                            <option value="<?= $s ?>" <?= $fields['status'] === $s ? 'selected' : '' ?>>
                                <?= ucwords(str_replace('_', ' ', $s)) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3"><?= e($fields['notes'] ?? '') ?></textarea>
                </div>
                <div class="col-12 d-flex justify-content-between">
                    <div>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                        <a href="<?= APP_URL ?>/jobs/index.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                    </div>
                    <?php if (isAdmin()): ?>
                    <button type="submit" name="delete_job" value="1" class="btn btn-outline-danger"
                        onclick="return confirm('Delete this job? This cannot be undone.')">
                        Delete Job
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
document.getElementById('serviceTypeSelect').addEventListener('change', function() {
    document.getElementById('customServiceWrap').style.display = this.value === 'Other' ? 'block' : 'none';
});
</script>

<?php include __DIR__ . '/../layout_end.php'; ?>
