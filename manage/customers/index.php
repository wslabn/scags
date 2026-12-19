<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
$pageTitle = 'Customers';

$db = getDB();
$search = trim($_GET['q'] ?? '');

if ($search !== '') {
    $like = '%' . $search . '%';
    $stmt = $db->prepare("SELECT * FROM customers WHERE first_name LIKE ? OR last_name LIKE ? OR phone LIKE ? OR email LIKE ? OR city LIKE ? ORDER BY last_name, first_name");
    $stmt->execute([$like, $like, $like, $like, $like]);
} else {
    $stmt = $db->query("SELECT * FROM customers ORDER BY last_name, first_name");
}
$customers = $stmt->fetchAll();

$successMsg = flash('success');

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Customers</h4>
    <a href="<?= APP_URL ?>/customers/add.php" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Add Customer
    </a>
</div>

<?php if ($successMsg): ?>
    <div class="alert alert-success"><?= e($successMsg) ?></div>
<?php endif; ?>

<div class="card border-0 shadow-sm">
    <div class="card-header bg-white">
        <form method="get" class="d-flex gap-2">
            <input type="text" name="q" class="form-control form-control-sm" placeholder="Search name, phone, email, city…" value="<?= e($search) ?>">
            <button class="btn btn-sm btn-outline-secondary">Search</button>
            <?php if ($search): ?><a href="?" class="btn btn-sm btn-outline-danger">Clear</a><?php endif; ?>
        </form>
    </div>
    <div class="card-body p-0">
        <?php if (empty($customers)): ?>
            <p class="text-muted p-3 mb-0">No customers found.</p>
        <?php else: ?>
        <div class="table-responsive">
            <table class="table table-hover mb-0 align-middle">
                <thead class="table-light">
                    <tr>
                        <th>Name</th>
                        <th>Phone</th>
                        <th>Email</th>
                        <th>City</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($customers as $c): ?>
                    <tr>
                        <td>
                            <a href="<?= APP_URL ?>/customers/view.php?id=<?= $c['id'] ?>" class="fw-semibold text-decoration-none">
                                <?= e($c['first_name'] . ' ' . $c['last_name']) ?>
                            </a>
                        </td>
                        <td><?= e($c['phone'] ?? '–') ?></td>
                        <td><?= e($c['email'] ?? '–') ?></td>
                        <td><?= e($c['city'] ?? '–') ?></td>
                        <td class="text-end">
                            <a href="<?= APP_URL ?>/customers/view.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-outline-secondary">View</a>
                            <a href="<?= APP_URL ?>/customers/edit.php?id=<?= $c['id'] ?>" class="btn btn-sm btn-outline-primary">Edit</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
        <?php endif; ?>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>
