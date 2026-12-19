<?php
require_once __DIR__ . '/../auth.php';
requireLogin();

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT * FROM expenses WHERE id = ?");
$stmt->execute([$id]);
$expense = $stmt->fetch();

if (!$expense) {
    header('Location: ' . APP_URL . '/expenses/index.php');
    exit;
}

$pageTitle  = 'Edit Expense';
$categories = ['fuel','equipment','supplies','marketing','labor','misc'];
$errors     = [];
$fields     = $expense;

// Delete handler
if (isset($_POST['delete_expense']) && isAdmin()) {
    $db->prepare("DELETE FROM expenses WHERE id = ?")->execute([$id]);
    flash('success', 'Expense deleted.');
    header('Location: ' . APP_URL . '/expenses/index.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_expense'])) {
    $fields['expense_date'] = trim($_POST['expense_date'] ?? '');
    $fields['category']     = trim($_POST['category'] ?? 'misc');
    $fields['amount']       = trim($_POST['amount'] ?? '');
    $fields['vendor']       = trim($_POST['vendor'] ?? '');
    $fields['notes']        = trim($_POST['notes'] ?? '');

    if ($fields['expense_date'] === '') $errors[] = 'Date is required.';
    if ($fields['amount'] === '' || !is_numeric($fields['amount']) || (float)$fields['amount'] <= 0)
        $errors[] = 'A valid amount is required.';

    if (empty($errors)) {
        $stmt = $db->prepare("UPDATE expenses SET expense_date=?,category=?,amount=?,vendor=?,notes=? WHERE id=?");
        $stmt->execute([
            $fields['expense_date'],
            $fields['category'],
            (float)$fields['amount'],
            $fields['vendor'],
            $fields['notes'],
            $id,
        ]);
        flash('success', 'Expense updated.');
        header('Location: ' . APP_URL . '/expenses/index.php');
        exit;
    }
}

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Edit Expense</h4>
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
                    <input type="text" name="vendor" class="form-control" value="<?= e($fields['vendor'] ?? '') ?>">
                </div>
                <div class="col-12">
                    <label class="form-label">Notes</label>
                    <textarea name="notes" class="form-control" rows="3"><?= e($fields['notes'] ?? '') ?></textarea>
                </div>
                <div class="col-12 d-flex justify-content-between">
                    <div>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                        <a href="<?= APP_URL ?>/expenses/index.php" class="btn btn-outline-secondary ms-2">Cancel</a>
                    </div>
                    <?php if (isAdmin()): ?>
                    <button type="submit" name="delete_expense" value="1" class="btn btn-outline-danger"
                        onclick="return confirm('Delete this expense?')">
                        Delete
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<?php include __DIR__ . '/../layout_end.php'; ?>
