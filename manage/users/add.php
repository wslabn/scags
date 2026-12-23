<?php
require_once __DIR__ . '/../auth.php';
requireAdmin();
$pageTitle = 'Add User';

$errors = [];
$fields = ['name'=>'','email'=>'','role'=>'employee','payroll_id'=>'','password'=>'','password2'=>''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fields['name']      = trim($_POST['name'] ?? '');
    $fields['email']     = trim($_POST['email'] ?? '');
    $fields['role']      = $_POST['role'] ?? 'employee';
    $fields['payroll_id'] = trim($_POST['payroll_id'] ?? '');
    $fields['password']  = $_POST['password'] ?? '';
    $fields['password2'] = $_POST['password2'] ?? '';

    if (strlen($fields['payroll_id']) > 50) $errors[] = 'Payroll ID can be at most 50 characters.';
    if ($fields['name'] === '')    $errors[] = 'Name is required.';
    if ($fields['email'] === '')   $errors[] = 'Email is required.';
    if ($fields['password'] === '') $errors[] = 'Password is required.';
    if (strlen($fields['password']) < 8) $errors[] = 'Password must be at least 8 characters.';
    if ($fields['password'] !== $fields['password2']) $errors[] = 'Passwords do not match.';

    if (empty($errors)) {
        $db   = getDB();
        $check = $db->prepare("SELECT id FROM users WHERE email = ?");
        $check->execute([$fields['email']]);
        if ($check->fetch()) {
            $errors[] = 'That email is already in use.';
        }
    }

    if (empty($errors)) {
        $db   = getDB();
        $hash = password_hash($fields['password'], PASSWORD_DEFAULT);
        $stmt = $db->prepare("INSERT INTO users (name, email, password, role, payroll_id) VALUES (?,?,?,?,?)");
        $stmt->execute([$fields['name'], $fields['email'], $hash, $fields['role'], $fields['payroll_id'] !== '' ? $fields['payroll_id'] : null]);
        flash('success', 'User created successfully.');
        header('Location: ' . APP_URL . '/users/index.php');
        exit;
    }
}

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Add User</h4>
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
                <div class="col-12">
                    <label class="form-label">Role</label>
                    <select name="role" class="form-select">
                        <option value="employee" <?= $fields['role'] === 'employee' ? 'selected' : '' ?>>Employee</option>
                        <option value="admin" <?= $fields['role'] === 'admin' ? 'selected' : '' ?>>Admin</option>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Password <span class="text-danger">*</span></label>
                    <input type="password" name="password" class="form-control" required minlength="8">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Confirm Password <span class="text-danger">*</span></label>
                    <input type="password" name="password2" class="form-control" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Payroll ID <span class="text-muted small">(optional, matches your payroll system)</span></label>
                    <input type="text" name="payroll_id" class="form-control" maxlength="50" value="<?= e($fields['payroll_id'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Create User</button>
                    <a href="<?= APP_URL ?>/users/index.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>
