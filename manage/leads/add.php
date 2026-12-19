<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
$pageTitle = 'Add Lead';

$db    = getDB();
$users = $db->query("SELECT id, name FROM users WHERE active = 1 ORDER BY name")->fetchAll();

// Pre-fill from inquiry if converting
$inq = null;
if (!empty($_GET['inquiry_id'])) {
    $stmt = $db->prepare("SELECT * FROM quote_requests WHERE id = ?");
    $stmt->execute([(int)$_GET['inquiry_id']]);
    $inq = $stmt->fetch();
}

$errors = [];
$fields = [
    'inquiry_id'    => $inq['id'] ?? '',
    'name'          => $inq['name'] ?? '',
    'phone'         => $inq['phone'] ?? '',
    'email'         => $inq['email'] ?? '',
    'address'       => $inq['address'] ?? '',
    'service'       => $inq['service'] ?? '',
    'property_type' => 'residential',
    'est_value'     => '',
    'follow_up_date'=> '',
    'assigned_to'   => '',
    'notes'         => $inq ? 'From website inquiry: ' . ($inq['message'] ?? '') : '',
    'status'        => 'new',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($fields as $k => $_) {
        $fields[$k] = trim($_POST[$k] ?? '');
    }
    $fields['assigned_to'] = $_POST['assigned_to'] !== '' ? (int)$_POST['assigned_to'] : null;
    $fields['est_value']   = $_POST['est_value'] !== '' ? (float)$_POST['est_value'] : null;

    if ($fields['name'] === '')  $errors[] = 'Name is required.';
    if ($fields['phone'] === '') $errors[] = 'Phone is required.';
    if ($fields['service'] === '') $errors[] = 'Service is required.';

    if (empty($errors)) {
        $stmt = $db->prepare("
            INSERT INTO leads (inquiry_id, name, phone, email, address, service, property_type, est_value, follow_up_date, assigned_to, notes, status)
            VALUES (?,?,?,?,?,?,?,?,?,?,?,?)
        ");
        $stmt->execute([
            $fields['inquiry_id'] ?: null,
            $fields['name'], $fields['phone'], $fields['email'],
            $fields['address'], $fields['service'], $fields['property_type'],
            $fields['est_value'],
            $fields['follow_up_date'] ?: null,
            $fields['assigned_to'],
            $fields['notes'], $fields['status'],
        ]);
        $leadId = $db->lastInsertId();

        // Mark inquiry as converted
        if ($fields['inquiry_id']) {
            $db->prepare("UPDATE quote_requests SET status='converted' WHERE id=?")
               ->execute([$fields['inquiry_id']]);
        }

        flash('success', 'Lead created.');
        header('Location: ' . APP_URL . '/leads/view.php?id=' . $leadId);
        exit;
    }
}

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Add Lead <?= $inq ? '<span class="text-muted fw-normal fs-6">from inquiry</span>' : '' ?></h4>
    <a href="<?= APP_URL ?>/leads/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body">
        <form method="post" novalidate>
            <input type="hidden" name="inquiry_id" value="<?= e($fields['inquiry_id']) ?>">
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Full Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" value="<?= e($fields['name']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Phone <span class="text-danger">*</span></label>
                    <input type="text" name="phone" class="form-control" value="<?= e($fields['phone']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?= e($fields['email']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Property Address</label>
                    <input type="text" name="address" class="form-control" value="<?= e($fields['address']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Service Requested <span class="text-danger">*</span></label>
                    <input type="text" name="service" class="form-control" value="<?= e($fields['service']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Property Type</label>
                    <select name="property_type" class="form-select">
                        <option value="residential" <?= $fields['property_type'] === 'residential' ? 'selected' : '' ?>>Residential</option>
                        <option value="commercial"  <?= $fields['property_type'] === 'commercial'  ? 'selected' : '' ?>>Commercial</option>
                    </select>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Estimated Value ($)</label>
                    <input type="number" name="est_value" class="form-control" step="0.01" min="0" value="<?= e($fields['est_value']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Follow-up Date</label>
                    <input type="date" name="follow_up_date" class="form-control" value="<?= e($fields['follow_up_date']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Status</label>
                    <select name="status" class="form-select">
                        <?php foreach (['new','contacted','quoted','won','lost'] as $s): ?>
                            <option value="<?= $s ?>" <?= $fields['status'] === $s ? 'selected' : '' ?>><?= ucfirst($s) ?></option>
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
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3"><?= e($fields['notes']) ?></textarea>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save Lead</button>
                    <a href="<?= APP_URL ?>/leads/index.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>
