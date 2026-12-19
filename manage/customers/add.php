<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
$pageTitle = 'Add Customer';

$errors = [];
$fields = ['first_name'=>'','last_name'=>'','phone'=>'','email'=>'','address'=>'','city'=>'','state'=>'','zip'=>'','notes'=>''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach ($fields as $k => $_) {
        $fields[$k] = trim($_POST[$k] ?? '');
    }
    if ($fields['first_name'] === '') $errors[] = 'First name is required.';
    if ($fields['last_name'] === '')  $errors[] = 'Last name is required.';

    if (empty($errors)) {
        $db = getDB();
        $stmt = $db->prepare("INSERT INTO customers (first_name,last_name,phone,email,address,city,state,zip,notes) VALUES (?,?,?,?,?,?,?,?,?)");
        $stmt->execute([
            $fields['first_name'], $fields['last_name'], $fields['phone'],
            $fields['email'], $fields['address'], $fields['city'],
            $fields['state'], $fields['zip'], $fields['notes']
        ]);
        flash('success', 'Customer added successfully.');
        header('Location: ' . APP_URL . '/customers/index.php');
        exit;
    }
}

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Add Customer</h4>
    <a href="<?= APP_URL ?>/customers/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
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
                    <label class="form-label">First Name <span class="text-danger">*</span></label>
                    <input type="text" name="first_name" class="form-control" value="<?= e($fields['first_name']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Last Name <span class="text-danger">*</span></label>
                    <input type="text" name="last_name" class="form-control" value="<?= e($fields['last_name']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Phone</label>
                    <input type="text" name="phone" class="form-control" value="<?= e($fields['phone']) ?>">
                </div>
                <div class="col-md-6">
                    <label class="form-label">Email</label>
                    <input type="email" name="email" class="form-control" value="<?= e($fields['email']) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Address</label>
                    <input type="text" name="address" class="form-control" value="<?= e($fields['address']) ?>">
                </div>
                <div class="col-md-5">
                    <label class="form-label">City</label>
                    <input type="text" name="city" class="form-control" value="<?= e($fields['city']) ?>">
                </div>
                <div class="col-md-4">
                    <label class="form-label">State</label>
                    <input type="text" name="state" class="form-control" value="<?= e($fields['state']) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Zip</label>
                    <input type="text" name="zip" class="form-control" value="<?= e($fields['zip']) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3"><?= e($fields['notes']) ?></textarea>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save Customer</button>
                    <a href="<?= APP_URL ?>/customers/index.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>
