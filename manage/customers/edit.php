<?php
require_once __DIR__ . '/../auth.php';
require_once __DIR__ . '/../lib/invoices.php';
require_once __DIR__ . '/../lib/siteentries.php';
requireLogin();

$db = getDB();
$id = (int)($_GET['id'] ?? 0);
$stmt = $db->prepare("SELECT * FROM customers WHERE id = ?");
$stmt->execute([$id]);
$customer = $stmt->fetch();

if (!$customer) {
    header('Location: ' . APP_URL . '/customers/index.php');
    exit;
}

$pageTitle = 'Edit Customer';
$errors = [];
$fields = $customer;

if (isset($_POST['delete_customer']) && isAdmin()) {
    if (customerHasInvoices($db, $id)) {
        $errors[] = 'This customer has invoices and cannot be deleted. Invoices are kept for your records.';
    } else {
        deleteSiteFilesFor($db, 'customer_id', $id);   // the photo files; the database removes the entries
        $db->prepare("DELETE FROM customers WHERE id = ?")->execute([$id]);
        flash('success', 'Customer deleted.');
        header('Location: ' . APP_URL . '/customers/index.php');
        exit;
    }
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && !isset($_POST['delete_customer'])) {
    foreach (['type','first_name','last_name','phone','email','address','city','state','zip','notes'] as $k) {
        $fields[$k] = trim($_POST[$k] ?? '');
    }
    if ($fields['first_name'] === '') $errors[] = 'First name / company name is required.';
    if ($fields['last_name'] === '' && $fields['type'] === 'residential') $errors[] = 'Last name is required.';

    if (empty($errors)) {
        $stmt = $db->prepare("UPDATE customers SET type=?,first_name=?,last_name=?,phone=?,email=?,address=?,city=?,state=?,zip=?,notes=? WHERE id=?");
        $stmt->execute([
            $fields['type'], $fields['first_name'], $fields['last_name'],
            $fields['phone'], $fields['email'], $fields['address'],
            $fields['city'], $fields['state'], $fields['zip'], $fields['notes'], $id
        ]);
        flash('success', 'Customer updated successfully.');
        header('Location: ' . APP_URL . '/customers/view.php?id=' . $id);
        exit;
    }
}

include __DIR__ . '/../layout.php';
?>

<div class="d-flex justify-content-between align-items-center mb-4">
    <h4 class="mb-0">Edit Customer</h4>
    <a href="<?= APP_URL ?>/customers/view.php?id=<?= $id ?>" class="btn btn-outline-secondary btn-sm">← Back</a>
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
                <div class="col-12">
                    <label class="form-label">Customer Type</label>
                    <div class="d-flex gap-3">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="type" id="typeRes" value="residential"
                                <?= $fields['type'] === 'residential' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="typeRes">Residential</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="type" id="typeCom" value="commercial"
                                <?= $fields['type'] === 'commercial' ? 'checked' : '' ?>>
                            <label class="form-check-label" for="typeCom">Commercial</label>
                        </div>
                    </div>
                </div>
                <div class="col-md-6">
                    <label class="form-label" id="firstNameLabel">First Name <span class="text-danger">*</span></label>
                    <input type="text" name="first_name" class="form-control" value="<?= e($fields['first_name']) ?>" required>
                </div>
                <div class="col-md-6" id="lastNameWrap">
                    <label class="form-label">Last Name <span class="text-danger">*</span></label>
                    <input type="text" name="last_name" class="form-control" value="<?= e($fields['last_name']) ?>">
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
                <div class="col-12 d-flex justify-content-between">
                    <div>
                        <button type="submit" class="btn btn-primary">Save Changes</button>
                        <a href="<?= APP_URL ?>/customers/view.php?id=<?= $id ?>" class="btn btn-outline-secondary ms-2">Cancel</a>
                    </div>
                    <?php if (isAdmin()): ?>
                    <button type="submit" name="delete_customer" value="1" class="btn btn-outline-danger"
                        onclick="return confirm('Delete this customer and all their jobs? This cannot be undone.')">
                        Delete Customer
                    </button>
                    <?php endif; ?>
                </div>
            </div>
        </form>
    </div>
</div>

<script>
function updateLabels() {
    var isCom = document.getElementById('typeCom').checked;
    document.getElementById('firstNameLabel').innerHTML = (isCom ? 'Company Name' : 'First Name') + ' <span class="text-danger">*</span>';
    document.getElementById('lastNameWrap').style.display = isCom ? 'none' : '';
}
document.querySelectorAll('input[name="type"]').forEach(r => r.addEventListener('change', updateLabels));
updateLabels();
</script>

<?php include __DIR__ . '/../layout_end.php'; ?>
