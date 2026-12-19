<?php
require_once __DIR__ . '/../auth.php';
requireAdmin();

$db = getDB();
$id = (int)($_GET['id'] ?? 0);

$service = null;
if ($id) {
    $stmt = $db->prepare("SELECT * FROM services WHERE id = ?");
    $stmt->execute([$id]);
    $service = $stmt->fetch();
    if (!$service) {
        header('Location: ' . APP_URL . '/services/index.php');
        exit;
    }
}

$pageTitle = $id ? 'Edit Service' : 'Add Service';
$errors    = [];
$fields    = [
    'name'        => $service['name']        ?? '',
    'description' => $service['description'] ?? '',
    'icon'        => $service['icon']        ?? '',
    'active'      => $service['active']      ?? 1,
    'sort_order'  => $service['sort_order']  ?? 0,
];

// Delete handler
if (isset($_POST['delete_service'])) {
    $db->prepare("DELETE FROM services WHERE id = ?")->execute([$id]);
    flash('success', 'Service deleted.');
    header('Location: ' . APP_URL . '/services/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_service'])) {
    $fields['name']        = trim($_POST['name'] ?? '');
    $fields['description'] = trim($_POST['description'] ?? '');
    $fields['icon']        = trim($_POST['icon'] ?? '');
    $fields['active']      = isset($_POST['active']) ? 1 : 0;
    $fields['sort_order']  = (int)($_POST['sort_order'] ?? 0);

    if ($fields['name'] === '') $errors[] = 'Service name is required.';

    if (empty($errors)) {
        if ($id) {
            $db->prepare("UPDATE services SET name=?,description=?,icon=?,active=?,sort_order=? WHERE id=?")
               ->execute([$fields['name'], $fields['description'], $fields['icon'], $fields['active'], $fields['sort_order'], $id]);
            flash('success', 'Service updated. Changes are now live on the website.');
        } else {
            $db->prepare("INSERT INTO services (name,description,icon,active,sort_order) VALUES (?,?,?,?,?)")
               ->execute([$fields['name'], $fields['description'], $fields['icon'], $fields['active'], $fields['sort_order']]);
            $newId = $db->lastInsertId();
            flash('success', 'Service added. You can now add its property fields.');
            header('Location: ' . APP_URL . '/services/properties.php?service_id=' . $newId);
            exit;
        }
        header('Location: ' . APP_URL . '/services/index.php');
        exit;
    }
}

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0"><?= $id ? 'Edit Service' : 'Add Service' ?></h4>
    <a href="<?= APP_URL ?>/services/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm" style="max-width:560px">
    <div class="card-body">
        <form method="post" novalidate>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label">Service Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" value="<?= e($fields['name']) ?>" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Description <span class="text-muted small">(shown on website)</span></label>
                    <input type="text" name="description" class="form-control" value="<?= e($fields['description']) ?>"
                           placeholder="Short description of the service">
                </div>
                <div class="col-md-4">
                    <label class="form-label">Icon <span class="text-muted small">(emoji or unicode)</span></label>
                    <input type="text" name="icon" class="form-control" value="<?= e($fields['icon']) ?>"
                           placeholder="e.g. 💧" style="font-size:20px">
                    <?php if ($fields['icon']): ?>
                        <div class="mt-1 text-center" style="font-size:32px"><?= e($fields['icon']) ?></div>
                    <?php endif; ?>
                </div>
                <div class="col-md-4">
                    <label class="form-label">Sort Order</label>
                    <input type="number" name="sort_order" class="form-control" value="<?= (int)$fields['sort_order'] ?>" min="0">
                    <div class="form-text">Lower numbers appear first.</div>
                </div>
                <div class="col-md-4 d-flex align-items-end pb-1">
                    <div class="form-check">
                        <input class="form-check-input" type="checkbox" name="active" id="activeCheck"
                               value="1" <?= $fields['active'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="activeCheck">Active</label>
                        <div class="form-text">Inactive services are hidden from the website and job form.</div>
                    </div>
                </div>
                <div class="col-12 d-flex justify-content-between">
                    <div>
                        <button type="submit" class="btn btn-primary">
                            <?= $id ? 'Save Changes' : 'Add Service' ?>
                        </button>
                        <a href="<?= APP_URL ?>/services/index.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                    </div>
                    <?php if ($id): ?>
                        <button type="submit" name="delete_service" value="1" class="btn btn-outline-danger"
                            onclick="return confirm('Delete this service and all its property definitions? Jobs already created will not be affected.')">
                            Delete
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<?php if ($id): ?>
<div class="mt-3">
    <a href="<?= APP_URL ?>/services/properties.php?service_id=<?= $id ?>" class="btn btn-outline-secondary btn-sm">
        <i class="bi bi-list-ul"></i> Manage Property Fields
    </a>
</div>
<?php endif; ?>

<?php include __DIR__ . '/../layout_end.php'; ?>
