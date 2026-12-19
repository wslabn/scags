<?php
require_once __DIR__ . '/../auth.php';
requireLogin();
$pageTitle = 'Add Expense';

$categories = ['fuel','equipment','supplies','marketing','labor','misc'];
$errors = [];
$fields = [
    'expense_date' => date('Y-m-d'),
    'category'     => 'misc',
    'amount'       => '',
    'vendor'       => '',
    'notes'        => '',
];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $fields['expense_date'] = trim($_POST['expense_date'] ?? '');
    $fields['category']     = trim($_POST['category'] ?? 'misc');
    $fields['amount']       = trim($_POST['amount'] ?? '');
    $fields['vendor']       = trim($_POST['vendor'] ?? '');
    $fields['notes']        = trim($_POST['notes'] ?? '');

    if ($fields['expense_date'] === '') $errors[] = 'Date is required.';
    if ($fields['amount'] === '' || !is_numeric($fields['amount']) || (float)$fields['amount'] <= 0)
        $errors[] = 'A valid amount is required.';

    if (empty($errors)) {
        $user = currentUser();
        $db   = getDB();
        $stmt = $db->prepare("INSERT INTO expenses (expense_date,category,amount,vendor,notes,created_by) VALUES (?,?,?,?,?,?)");
        $stmt->execute([
            $fields['expense_date'],
            $fields['category'],
            (float)$fields['amount'],
            $fields['vendor'],
            $fields['notes'],
            $user['id'],
        ]);
        flash('success', 'Expense added.');
        header('Location: ' . APP_URL . '/expenses/index.php');
        exit;
    }
}

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Add Expense</h4>
    <a href="<?= APP_URL ?>/expenses/index.php" class="btn btn-outline-secondary btn-sm">← Back</a>
</div>

<?php if ($errors): ?>
    <div class="alert alert-danger">
        <?php foreach ($errors as $err): ?><div><?= e($err) ?></div><?php endforeach; ?>
    </div>
<?php endif; ?>

<div class="card border-0 shadow-sm" style="max-width:600px">
    <div class="card-body">
        <form method="post" novalidate>
            <div class="row g-3">
                <div class="col-md-6">
                    <label class="form-label">Date <span class="text-danger">*</span></label>
                    <input type="date" name="expense_date" class="form-control" value="<?= e($fields['expense_date']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Category</label>
                    <select name="category" class="form-select">
                        <?php foreach ($categories as $cat): ?>
                            <option value="<?= $cat ?>" <?= $fields['category'] === $cat ? 'selected' : '' ?>><?= ucfirst($cat) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Amount ($) <span class="text-danger">*</span></label>
                    <input type="number" name="amount" class="form-control" step="0.01" min="0.01"
                           value="<?= e($fields['amount']) ?>" required>
                </div>
                <div class="col-md-6">
                    <label class="form-label">Vendor</label>
                    <input type="text" name="vendor" class="form-control" value="<?= e($fields['vendor']) ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3"><?= e($fields['notes']) ?></textarea>
                </div>
                <div class="col-12">
                    <button type="submit" class="btn btn-primary">Save Expense</button>
                    <a href="<?= APP_URL ?>/expenses/index.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                </div>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>
