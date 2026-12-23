<?php
require_once __DIR__ . '/../auth.php';
requireAdmin();

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT id, name, email, role, active, payroll_id FROM users WHERE id = ?");
$stmt->execute([$id]);
$userRow = $stmt->fetch();

if (!$userRow) {
    header('Location: ' . APP_URL . '/users/index.php');
    exit;
}

$pageTitle = 'Edit User';
$errors    = [];
$fields    = $userRow;
$fields['password']  = '';
$fields['password2'] = '';

$currentUserId = currentUser()['id'];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fields['name']      = trim($_POST['name'] ?? '');
    $fields['email']     = trim($_POST['email'] ?? '');
    $fields['payroll_id'] = trim($_POST['payroll_id'] ?? '');
    $fields['role']      = $_POST['role'] ?? 'employee';
    $fields['active']    = isset($_POST['active']) ? 1 : 0;
    $fields['password']  = $_POST['password'] ?? '';
    $fields['password2'] = $_POST['password2'] ?? '';

    if (strlen($fields['payroll_id']) > 50) $errors[] = 'Payroll ID can be at most 50 characters.';
    if ($fields['name'] === '')  $errors[] = 'Name is required.';
    if ($fields['email'] === '') $errors[] = 'Email is required.';

    // Don't let admin deactivate themselves
    if ((int)$id === (int)$currentUserId && !$fields['active']) {
        $errors[] = 'You cannot deactivate your own account.';
        $fields['active'] = 1;
    }

    if ($fields['password'] !== '') {
        if (strlen($fields['password']) < 8) $errors[] = 'Password must be at least 8 characters.';
        if ($fields['password'] !== $fields['password2']) $errors[] = 'Passwords do not match.';
    }

    if (empty($errors)) {
        if ($fields['password'] !== '') {
            $hash = password_hash($fields['password'], PASSWORD_DEFAULT);
            $db->prepare("UPDATE users SET name=?,email=?,role=?,active=?,payroll_id=?,password=? WHERE id=?")
               ->execute([$fields['name'], $fields['email'], $fields['role'], $fields['active'], $fields['payroll_id'] !== '' ? $fields['payroll_id'] : null, $hash, $id]);
        } else {
            $db->prepare("UPDATE users SET name=?,email=?,role=?,active=?,payroll_id=? WHERE id=?")
               ->execute([$fields['name'], $fields['email'], $fields['role'], $fields['active'], $fields['payroll_id'] !== '' ? $fields['payroll_id'] : null, $id]);
        }
        flash('success', 'User updated.');
        header('Location: ' . APP_URL . '/users/index.php');
        exit;
    }
}

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Edit User</h4>
    <a href="<?= APP_URL ?>/users/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm" style="max-width:520px">
    <div class="card-body">
        <form method="post" novalidate>
            <div class="row g-3">
                <div class="col-12">
                    <label class="form-label">Full Name <span class="text-danger">*</span></label>
                    <input type="text" name="name" class="form-control" value="<?= e($fields['name']) ?>" required>
                </div>
                <div class="col-12">
                    <label class="form-label">Email <span class="text-danger">*</span></label>
                    <input type="email" name="email" class="form-control" value="<?= e($fields['email']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Role</label>
                    <select name="role" class="form-select">
                        <option value="employee" <?= $fields['role'] === 'employee' ? 'selected' : '' ?>>Employee</option>
                        <option value="admin" <?= $fields['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Payroll ID <span class="text-muted small">(optional, matches your payroll system)</span></label>
                    <input type="text" name="payroll_id" class="form-control" maxlength="50" value="<?= e($fields['payroll_id'] ?? '') ?>">
                </div>
                <div class="col-md-6 d-flex align-items-end">
                    <div class="form-check mb-2">
                        <input class="form-check-input" type="checkbox" name="active" id="activeCheck"
                               value="1" <?= $fields['active'] ? 'checked' : '' ?>>
                        <label class="form-check-label" for="activeCheck">Active</label>
                    </div>
                </div>
                <div class="col-12">
                    <p class="text-muted small mb-1">Leave password fields blank to keep the current password.</p>
                </div>
                <div class="col-md-6">
                    <label class="form-label">New Password</label>
                    <input type="password" name="password" class="form-control" minlength="8">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Confirm Password</label>
                    <input type="password" name="password2" class="form-control">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                    <a href="<?= APP_URL ?>/users/index.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>
