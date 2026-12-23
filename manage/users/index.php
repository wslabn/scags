<?php
require_once __DIR__ . '/../auth.php';
requireAdmin();
$pageTitle = 'Users';

$db    = getDB();
$users = $db->query("SELECT id, name, email, role, active, payroll_id, created_at FROM users ORDER BY name")->fetchAll();

$successMsg = flash('success');
include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Users</h4>
    <a href="<?= APP_URL ?>/users/add.php" class="btn btn-primary">
        <i class="bi bi-plus-lg"></i> Add User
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
                        <th>Name</th>
                        <th>Email</th>
                        <th>Role</th>
                        <th>Payroll ID</th>
                        <th>Status</th>
                        <th>Added</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                <?php foreach ($users as $u): ?>
                    <tr>
                        <td><?= e($u['name']) ?></td>
                        <td><?= e($u['email']) ?></td>
                        <td><span class="badge bg-<?= $u['role'] === 'admin' ? 'primary' : 'secondary' ?>"><?= e($u['role']) ?></span></td>
                        <td class="text-muted"><?= e($u['payroll_id'] ?? '') ?: '–' ?></td>
                        <td>
                            <?php if ($u['active']): ?>
                                <span class="badge bg-success">Active</span>
                            <?php else: ?>
                                <span class="badge bg-danger">Inactive</span>
                            <?php endif; ?>
                        </td>
                        <td><?= e(date('M j, Y', strtotime($u['created_at']))) ?></td>
                        <td>
                            <a href="<?= APP_URL ?>/users/edit.php?id=<?= $u['id'] ?>" class="btn btn-sm btn-outline-secondary">Edit</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>
