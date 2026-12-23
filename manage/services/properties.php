<?php
require_once __DIR__ . '/../auth.php';
requireAdmin();
require_once __DIR__ . '/../lib/icons.php';
$extraHead = iconStylesheetTags(['fa'], APP_URL . '/assets/vendor');

$db        = getDB();
$serviceId = (int)($_GET['service_id'] ?? 0);
$stmt      = $db->prepare("SELECT * FROM services WHERE id = ?");
$stmt->execute([$serviceId]);
$service   = $stmt->fetch();

if (!$service) {
    header('Location: ' . APP_URL . '/services/index.php');
    exit;
}

$pageTitle = 'Properties – ' . $service['name'];

// Handle add/edit/delete
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $propId      = (int)($_POST['prop_id'] ?? 0);
    $fieldName   = trim(preg_replace('/[^a-z0-9_]/', '_', strtolower($_POST['field_name'] ?? '')));
    $fieldLabel  = trim($_POST['field_label'] ?? '');
    $fieldType   = $_POST['field_type'] ?? 'text';
    $fieldOpts   = trim($_POST['field_options'] ?? '');
    $sortOrder   = (int)($_POST['sort_order'] ?? 0);

    if (isset($_POST['delete_prop'])) {
        $db->prepare("DELETE FROM service_properties WHERE id = ? AND service_id = ?")->execute([$propId, $serviceId]);
        flash('success', 'Property deleted.');
    } elseif ($propId) {
        $db->prepare("UPDATE service_properties SET field_name=?,field_label=?,field_type=?,field_options=?,sort_order=? WHERE id=? AND service_id=?")
           ->execute([$fieldName, $fieldLabel, $fieldType, $fieldOpts ?: null, $sortOrder, $propId, $serviceId]);
        flash('success', 'Property updated.');
    } else {
        $db->prepare("INSERT INTO service_properties (service_id,field_name,field_label,field_type,field_options,sort_order) VALUES (?,?,?,?,?,?)")
           ->execute([$serviceId, $fieldName, $fieldLabel, $fieldType, $fieldOpts ?: null, $sortOrder]);
        flash('success', 'Property added.');
    }
    header('Location: ' . APP_URL . '/services/properties.php?service_id=' . $serviceId);
    exit;
}

$properties = $db->prepare("SELECT * FROM service_properties WHERE service_id = ? ORDER BY sort_order ASC, field_label ASC");
$properties->execute([$serviceId]);
$properties = $properties->fetchAll();

// Edit mode
$editing = null;
if (!empty($_GET['edit'])) {
    $stmt = $db->prepare("SELECT * FROM service_properties WHERE id = ? AND service_id = ?");
    $stmt->execute([(int)$_GET['edit'], $serviceId]);
    $editing = $stmt->fetch();
}

$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <div>
        <h4 class="mb-0">
            <?= renderServiceIcon($service['icon'] ?? '') ?> <?= e($service['name']) ?>
            <span class="text-muted fw-normal fs-6">— Property Fields</span>
        </h4>
    </div>
    <a href="<?= APP_URL ?>/services/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<p class="text-muted small mb-4">
    These fields appear on the job form when this service is selected. They are also shown in the job details modal on the schedule.
</p>

<div class="row g-4">
    <!-- Property list -->
    <div class="col-lg-7">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white"><strong>Fields</strong></div>
            <div class="card-body p-0">
                <?php if (empty($properties)): ?>
                    <p class="text-muted p-3 mb-0">No fields defined yet.</p>
                <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0 align-middle">
                        <thead class="table-light">
                            <tr>
                                <th>Order</th>
                                <th>Label</th>
                                <th>Field Name</th>
                                <th>Type</th>
                                <th>Options</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                        <?php foreach ($properties as $prop): ?>
                            <tr>
                                <td class="text-muted"><?= (int)$prop['sort_order'] ?></td>
                                <td class="fw-semibold"><?= e($prop['field_label']) ?></td>
                                <td><code><?= e($prop['field_name']) ?></code></td>
                                <td><?= e(ucfirst($prop['field_type'])) ?></td>
                                <td class="text-muted small"><?= e($prop['field_options'] ?? '—') ?></td>
                                <td>
                                    <a href="?service_id=<?= $serviceId ?>&edit=<?= $prop['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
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

    <!-- Add/Edit form -->
    <div class="col-lg-5">
        <div class="card border-0 shadow-sm">
            <div class="card-header bg-white">
                <strong><?= $editing ? 'Edit Field' : 'Add Field' ?></strong>
            </div>
            <div class="card-body">
                <form method="post" novalidate>
                    <?php if ($editing): ?>
                        <input type="hidden" name="prop_id" value="<?= $editing['id'] ?>">
                    <?php endif; ?>
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label">Label <span class="text-danger">*</span></label>
                            <input type="text" name="field_label" class="form-control"
                                   value="<?= e($editing['field_label'] ?? '') ?>"
                                   placeholder="e.g. Number of Stories" required>
                            <div class="form-text">What the user sees on the form.</div>
                        </div>
                        <div class="col-12">
                            <label class="form-label">Field Name <span class="text-danger">*</span></label>
                            <input type="text" name="field_name" class="form-control"
                                   value="<?= e($editing['field_name'] ?? '') ?>"
                                   placeholder="e.g. stories" required>
                            <div class="form-text">Lowercase, no spaces (auto-converted).</div>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Field Type</label>
                            <select name="field_type" class="form-select" id="fieldTypeSelect">
                                <?php foreach (['text','number','select','checkbox','textarea'] as $ft): ?>
                                    <option value="<?= $ft ?>" <?= ($editing['field_type'] ?? 'text') === $ft ? 'selected' : '' ?>>
                                        <?= ucfirst($ft) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label">Sort Order</label>
                            <input type="number" name="sort_order" class="form-control" min="0"
                                   value="<?= (int)($editing['sort_order'] ?? 0) ?>">
                        </div>
                        <div class="col-12" id="optionsWrap">
                            <label class="form-label">Options <span class="text-muted small">(comma-separated)</span></label>
                            <input type="text" name="field_options" class="form-control"
                                   value="<?= e($editing['field_options'] ?? '') ?>"
                                   placeholder="e.g. Option 1,Option 2,Option 3">
                            <div class="form-text">Required for select and checkbox types.</div>
                        </div>
                        <div class="col-12 d-flex justify-content-between">
                            <div>
                                <button type="submit" class="btn btn-primary btn-sm">
                                    <?= $editing ? 'Save Changes' : 'Add Field' ?>
                                </button>
                                <?php if ($editing): ?>
                                    <a href="?service_id=<?= $serviceId ?>" class="btn btn-outline-secondary btn-sm ms-2">Cancel</a>
                                <?php endif; ?>
                            </div>
                            <?php if ($editing): ?>
                                <button type="submit" name="delete_prop" value="1" class="btn btn-outline-danger btn-sm"
                                    onclick="return confirm('Delete this field?')">Delete</button>
                            <?php endif; ?>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
function toggleOptions() {
    var type = document.getElementById('fieldTypeSelect').value;
    document.getElementById('optionsWrap').style.display = (type === 'select' || type === 'checkbox') ? 'block' : 'none';
}
document.getElementById('fieldTypeSelect').addEventListener('change', toggleOptions);
toggleOptions();
</script>

<?php include __DIR__ . '/../layout_end.php'; ?>
