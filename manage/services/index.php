<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/icons.php';
requireAdmin();
$extraHead = iconStylesheetTags(['fa'], APP_URL . '/assets/vendor');
$pageTitle = 'Services';

$db       = getDB();
$services = $db->query("SELECT * FROM services ORDER BY sort_order ASC, name ASC")->fetchAll();

$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Services</h4>
    <a href="<?= APP_URL ?>/services/edit.php" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Add Service
    </a>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th style="width:50px">Order</th>
                        <th style="width:50px">Icon</th>
                        <th>Name</th>
                        <th>Description</th>
                        <th>Properties</th>
                        <th>Status</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($services as $svc): ?>
                    <?php
                    $propCount = $db->prepare("SELECT COUNT(*) FROM service_properties WHERE service_id = ?");
                    $propCount->execute([$svc['id']]);
                    $propCount = $propCount->fetchColumn();
                    ?>
                    <tr>
                        <td class="text-muted"><?= (int)$svc['sort_order'] ?></td>
                        <td style="font-size:24px"><?= renderServiceIcon($svc['icon'] ?? '') ?></td>
                        <td class="fw-semibold"><?= e($svc['name']) ?></td>
                        <td class="text-muted small"><?= e($svc['description'] ?? '') ?></td>
                        <td>
                            <a href="<?= APP_URL ?>/services/properties.php?service_id=<?= $svc['id'] ?>" class="text-decoration-none small">
                                <?= (int)$propCount ?> field<?= $propCount != 1 ? 's' : '' ?>
                            </a>
                        </td>
                        <td>
                            <?php if ($svc['active']): ?>
                                <span class="badge bg-success">Active</span>
                            <?php else: ?>
                                <span class="badge bg-secondary">Inactive</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end">
                            <a href="<?= APP_URL ?>/services/properties.php?service_id=<?= $svc['id'] ?>" class="btn btn-sm btn-outline-secondary">Properties</a>
                            <a href="<?= APP_URL ?>/services/edit.php?id=<?= $svc['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<p class="text-muted small mt-3">
    <i class="bi bi-info-circle"></i>
    Active services appear on the public website and in the job form. Inactive services are hidden from both.
</p>

<?php include __DIR__ . '/../layout_end.php'; ?>
