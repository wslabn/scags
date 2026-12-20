<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
require_once __DIR__ . '/properties_helper.php';
require_once __DIR__ . '/crew_notifications.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
require_once __DIR__ . '/../lib/phpmailer/Exception.php';
require_once __DIR__ . '/../lib/phpmailer/PHPMailer.php';
require_once __DIR__ . '/../lib/phpmailer/SMTP.php';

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
$customers = $db->query("SELECT id, type, first_name, last_name FROM customers ORDER BY last_name, first_name")->fetchAll();
$allUsers  = $db->query("SELECT id, name, email FROM users WHERE active = 1 ORDER BY name")->fetchAll();
$services  = $db->query("SELECT id, name, icon FROM services WHERE active = 1 ORDER BY sort_order, name")->fetchAll();

// Load locations for current customer
$locations = [];
if ($job['customer_id']) {
    $lstmt = $db->prepare("SELECT id, name FROM locations WHERE customer_id = ? ORDER BY name");
    $lstmt->execute([$job['customer_id']]);
    $locations = $lstmt->fetchAll();
}

// Load current crew
$crewStmt = $db->prepare("SELECT user_id FROM job_crew WHERE job_id = ?");
$crewStmt->execute([$id]);
$currentCrew = array_column($crewStmt->fetchAll(), 'user_id');

// Load current properties
$savedProps = loadJobProperties($db, $id);

$errors = [];
$fields = $job;
$fields['crew'] = $currentCrew;

// Delete handler
if (isset($_POST['delete_job']) && isAdmin()) {
    $db->prepare("DELETE FROM jobs WHERE id = ?")->execute([$id]);
    flash('success', 'Job deleted.');
    header('Location: ' . APP_URL . '/jobs/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_job'])) {
    $fields['customer_id']    = (int)($_POST['customer_id'] ?? 0);
    $fields['location_id']    = $_POST['location_id'] !== '' ? (int)$_POST['location_id'] : null;
    $fields['job_name']       = trim($_POST['job_name'] ?? '');
    $fields['service_id']     = (int)($_POST['service_id'] ?? 0);
    $fields['assigned_to']    = $_POST['assigned_to'] !== '' ? (int)$_POST['assigned_to'] : null;
    $fields['crew']           = array_map('intval', $_POST['crew'] ?? []);
    $fields['scheduled_date'] = trim($_POST['scheduled_date'] ?? '');
    $fields['start_time']     = trim($_POST['start_time'] ?? '');
    $fields['status']         = $_POST['status'] ?? 'scheduled';
    $fields['price']          = $_POST['price'] !== '' ? (float)$_POST['price'] : null;
    $fields['notes']          = trim($_POST['notes'] ?? '');

    if (!$fields['customer_id'])    $errors[] = 'Please select a customer.';
    if (!$fields['service_id'])     $errors[] = 'Please select a service.';
    if ($fields['job_name'] === '') $errors[] = 'Job name is required.';

    if (empty($errors)) {
        $serviceType = '';
        $sn = $db->prepare("SELECT name FROM services WHERE id = ?");
        $sn->execute([$fields['service_id']]);
        $serviceType = (string)$sn->fetchColumn();
        $db->prepare("UPDATE jobs SET customer_id=?,location_id=?,job_name=?,service_id=?,service_type=?,assigned_to=?,scheduled_date=?,start_time=?,status=?,price=?,notes=? WHERE id=?")
           ->execute([
               $fields['customer_id'], $fields['location_id'],
               $fields['job_name'], $fields['service_id'], $serviceType,
               $fields['assigned_to'],
               $fields['scheduled_date'] ?: null,
               $fields['start_time'] ?: null,
               $fields['status'], $fields['price'], $fields['notes'],
               $id,
           ]);

        // Save service properties
        saveJobProperties($db, $id, $fields['service_id']);

        // Update crew — find newly added members to notify
        $newCrew = $fields['crew'];
        if ($fields['assigned_to'] && !in_array($fields['assigned_to'], $newCrew)) {
            $newCrew[] = $fields['assigned_to'];
        }
        $addedCrew = array_diff($newCrew, $currentCrew);

        $db->prepare("DELETE FROM job_crew WHERE job_id = ?")->execute([$id]);
        foreach ($newCrew as $uid) {
            $db->prepare("INSERT IGNORE INTO job_crew (job_id,user_id,is_lead) VALUES (?,?,?)")
               ->execute([$id, $uid, $uid === $fields['assigned_to'] ? 1 : 0]);
        }

        // Only notify newly added crew members
        if ($addedCrew) {
            sendCrewNotifications($db, $id, array_values($addedCrew));
        }

        flash('success', 'Job updated successfully.');
        header('Location: ' . APP_URL . '/jobs/index.php');
        exit;
    }

    // Reload locations on validation fail
    if ($fields['customer_id']) {
        $lstmt = $db->prepare("SELECT id, name FROM locations WHERE customer_id = ? ORDER BY name");
        $lstmt->execute([$fields['customer_id']]);
        $locations = $lstmt->fetchAll();
    }
    $savedProps = $_POST['prop'] ?? [];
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

                <!-- Customer -->
                <div class="col-md-6">
                    <label class="form-label">Customer <span class="text-danger">*</span></label>
                    <select name="customer_id" class="form-select" id="customerSelect" required>
                        <option value="">— Select Customer —</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= $c['id'] ?>" data-type="<?= $c['type'] ?>"
                                <?= (int)$fields['customer_id'] === $c['id'] ? 'selected' : '' ?>>
                                <?= e($c['last_name'] ? $c['last_name'] . ', ' . $c['first_name'] : $c['first_name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Location -->
                <div class="col-md-6" id="locationWrap" style="<?= empty($locations) ? 'display:none' : '' ?>">
                    <label class="form-label">Location</label>
                    <select name="location_id" class="form-select" id="locationSelect">
                        <option value="">— Select Location —</option>
                        <?php foreach ($locations as $loc): ?>
                            <option value="<?= $loc['id'] ?>" <?= (int)$fields['location_id'] === $loc['id'] ? 'selected' : '' ?>>
                                <?= e($loc['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Service -->
                <div class="col-md-6">
                    <label class="form-label">Service <span class="text-danger">*</span></label>
                    <select name="service_id" class="form-select" id="serviceSelect" required>
                        <option value="">— Select Service —</option>
                        <?php foreach ($services as $svc): ?>
                            <option value="<?= $svc['id'] ?>" <?= (int)$fields['service_id'] === $svc['id'] ? 'selected' : '' ?>>
                                <?= e($svc['icon'] ?? '') ?> <?= e($svc['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Job Name -->
                <div class="col-md-6">
                    <label class="form-label">Job Name <span class="text-danger">*</span></label>
                    <input type="text" name="job_name" class="form-control"
                           value="<?= e($fields['job_name'] ?? '') ?>"
                           placeholder="e.g. Front driveway and house wash">
                </div>

                <!-- Date & Time -->
                <div class="col-md-4">
                    <label class="form-label">Scheduled Date</label>
                    <input type="date" name="scheduled_date" class="form-control" value="<?= e($fields['scheduled_date'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Start Time</label>
                    <input type="time" name="start_time" class="form-control" value="<?= e($fields['start_time'] ?? '') ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Price ($)</label>
                    <input type="number" name="price" class="form-control" step="0.01" min="0"
                           value="<?= $fields['price'] !== null ? e($fields['price']) : '' ?>">
                </div>

                <!-- Status -->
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

                <!-- Lead person -->
                <div class="col-md-4">
                    <label class="form-label">Lead Person</label>
                    <select name="assigned_to" class="form-select">
                        <option value="">— Unassigned —</option>
                        <?php foreach ($allUsers as $u): ?>
                            <option value="<?= $u['id'] ?>" <?= (int)$fields['assigned_to'] === $u['id'] ? 'selected' : '' ?>>
                                <?= e($u['name']) ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <!-- Crew -->
                <div class="col-md-4">
                    <label class="form-label">Additional Crew</label>
                    <div class="border rounded p-2" style="max-height:130px;overflow-y:auto">
                        <?php foreach ($allUsers as $u): ?>
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" name="crew[]"
                                   value="<?= $u['id'] ?>" id="crew_<?= $u['id'] ?>"
                                   <?= in_array($u['id'], $fields['crew']) ? 'checked' : '' ?>>
                            <label class="form-check-label small" for="crew_<?= $u['id'] ?>">
                                <?= e($u['name']) ?>
                            </label>
                        </div>
                        <?php endforeach; ?>
                    </div>
                    <div class="form-text">Newly added crew members will be notified by email.</div>
                </div>

                <!-- Notes -->
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3"><?= e($fields['notes'] ?? '') ?></textarea>
                </div>

                <!-- Dynamic service property fields -->
                <div class="col-12">
                    <div class="row g-3" id="servicePropsInner">
                        <?php if ($fields['service_id']): ?>
                            <?php renderPropertyFields($db, (int)$fields['service_id'], $savedProps) ?>
                        <?php endif; ?>
                    </div>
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
document.getElementById('customerSelect').addEventListener('change', function() {
    var customerId = this.value;
    var selectedType = this.options[this.selectedIndex].dataset.type;
    var wrap = document.getElementById('locationWrap');
    var sel  = document.getElementById('locationSelect');
    sel.innerHTML = '<option value="">— Select Location —</option>';
    wrap.style.display = 'none';
    if (customerId && selectedType === 'commercial') {
        fetch('<?= APP_URL ?>/jobs/get_locations.php?customer_id=' + customerId)
            .then(r => r.json())
            .then(function(locs) {
                if (locs.length) {
                    locs.forEach(function(l) {
                        var o = document.createElement('option');
                        o.value = l.id; o.textContent = l.name;
                        sel.appendChild(o);
                    });
                    wrap.style.display = 'block';
                }
            });
    }
});

document.getElementById('serviceSelect').addEventListener('change', function() {
    var serviceId = this.value;
    var inner = document.getElementById('servicePropsInner');
    inner.innerHTML = '';
    if (!serviceId) return;
    fetch('<?= APP_URL ?>/jobs/get_props.php?service_id=' + serviceId)
        .then(r => r.text())
        .then(function(html) { inner.innerHTML = html; });
});
</script>

<?php include __DIR__ . '/../layout_end.php'; ?>
